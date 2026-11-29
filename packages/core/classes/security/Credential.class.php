<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/
namespace core\security;

use equal\orm\Model;

class Credential extends Model {

    public static function getColumns(): array {
        return [
            'name' => [
                'type'        => 'string',
                'description' => 'Human-readable credential name.',
                'required'    => true
            ],

            'description' => [
                'type'        => 'string',
                'description' => 'Intended usage of the credential.'
            ],

            'credential_type_id' => [
                'type'           => 'many2one',
                'foreign_object' => 'core\\security\\CredentialType',
                'description'    => 'Type defining the expected credential secret format.',
                'required'       => true
            ],

            'secret' => [
                'type'        => 'string',
                'usage'       => 'secret',
                'description' => 'Encrypted credential payload.',
                'required'    => true,
                'readonly'    => true
            ],

            'secret_input' => [
                'type'        => 'string',
                'usage'       => 'text/json',
                'description' => 'Write-only credential payload input.',
                'default'     => function($values=[]) {
                    if(($values['state'] ?? null) !== 'draft') {
                        return null;
                    }

                    return self::computeSecretInput($values['credential_type_id'] ?? 0);
                },
                'onupdate'    => 'onupdateSecretInput'
            ]
        ];
    }

    public static function getActions(): array {
        return [
            'update_secret' => [
                'description' => 'Stores the credential secret supplied through the write-only input.',
                'policies'    => ['secret_editable'],
                'function'    => 'doUpdateSecret'
            ]
        ];
    }

    public static function getOperationPolicies(): array {
        return [
            EQ_R_UPDATE => [
                'secret'        => ['secret_editable'],
                'secret_input'  => ['secret_editable']
            ]
        ];
    }

    public static function getPolicies(): array {
        return [
            'secret_editable' => [
                'description' => 'Checks that the credential secret can be updated.',
                'function'    => 'policySecretEditable'
            ]
        ];
    }

    public static function onchange($event, $values, $self): array {
        $result = [];

        if(array_key_exists('credential_type_id', $event)) {
            $state = $values['state'] ?? null;
            $has_secret = false;

            if($self->count() > 0) {
                $credential = $self
                    ->read(['state', 'secret'])
                    ->first();

                $state = $credential['state'] ?? $state;
                $has_secret = isset($credential['secret']) && strlen($credential['secret']) > 0;
            }

            if($state !== 'draft' || $has_secret) {
                return [];
            }

            $result['secret_input'] = self::computeSecretInput($event['credential_type_id']);
        }
        return $result;
    }

    protected static function computeSecretInput($credential_type_id): ?string {

        $credentialType = CredentialType::id($credential_type_id)
            ->read(['secret_template'])
            ->first();

        return $credentialType['secret_template'] ?? null;
    }

    protected static function onupdateSecretInput($self, $values): void {
        $secret_input = $values['secret_input'] ?? null;
        if(!is_string($secret_input) || strlen($secret_input) === 0) {
            return;
        }

        $self->read(['state']);

        foreach($self as $id => $credential) {
            if($credential['state'] !== 'draft') {
                continue;
            }

            self::id($id)->do('update_secret', ['secret' => $secret_input]);
        }
    }

    protected static function doUpdateSecret($self, $values): void {
        $self->update([
            'secret'       => $values['secret'],
            'secret_input' => null,
            'state'        => 'draft'
        ]);
    }

    protected static function policySecretEditable($self): array {
        $result = [];

        $self->read(['state', 'secret']);

        foreach($self as $id => $credential) {
            if($credential['state'] !== 'draft') {
                $result[$id] = [
                    'secret_not_editable' => 'The credential secret can only be updated while the credential is in draft state.'
                ];
            }
            elseif(isset($credential['secret']) && strlen($credential['secret']) > 0) {
                $result[$id] = [
                    'secret_already_defined' => 'The credential secret cannot be updated once it has been defined.'
                ];
            }
        }

        return $result;
    }
}
