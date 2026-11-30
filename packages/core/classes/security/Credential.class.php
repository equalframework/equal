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
                'type'          => 'string',
                'usage'         => 'secret',
                'description'   => 'For security reasons, this value cannot be displayed.',
                'help'          => 'Encrypted credential payload, encrypted with private cipher key.',
                'readonly'      => true
            ],

            'secret_input' => [
                'type'        => 'string',
                'usage'       => 'text/json',
                'description' => 'Write-only credential payload input.',
                'help'        => 'Temporary input initialized from the credential type secret template while the credential is in draft state.
                    On update, its value is stored encrypted in `secret`, then cleared so it is not persisted nor returned.',
                'default'     => function($values=[]) {
                    if(($values['state'] ?? null) !== 'draft') {
                        return null;
                    }

                    return self::computeDefaultSecretInput($values['credential_type_id'] ?? 0);
                },
                'onupdate'    => 'onupdateSecretInput',
                'required'    => true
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

        if(array_key_exists('credential_type_id', $values) || array_key_exists('credential_type_id', $event) || array_key_exists('description', $event)) {
            $credential_type_id = array_key_exists('credential_type_id', $event)
                ? (int) $event['credential_type_id']
                : (int) ($values['credential_type_id'] ?? 0);
            $description = array_key_exists('description', $event)
                ? (string) ($event['description'] ?? '')
                : (string) ($values['description'] ?? '');
            $credential_type = CredentialType::id($credential_type_id)
                ->read(['code'])
                ->first();

            $result['name'] = trim(($credential_type['code'] ?? '').' '.$description);
        }

        if(array_key_exists('credential_type_id', $event) && array_key_exists('secret_input', $values)) {
            $result['secret_input'] = self::computeDefaultSecretInput($event['credential_type_id']);
        }

        return $result;
    }

    protected static function computeDefaultSecretInput(int $credential_type_id): ?string {
        $credentialType = CredentialType::id($credential_type_id)
            ->read(['secret_template'])
            ->first();

        return $credentialType['secret_template'] ?? null;
    }

    protected static function onupdateSecretInput($self, $values): void {
        $self->read(['secret_input']);

        foreach($self as $id => $credential) {
            self::id($id)->write(['secret' => $credential['secret_input'], 'secret_input' => null]);
        }
    }

    protected static function policySecretEditable($self): array {
        $result = [];

        $self->read(['secret']);

        foreach($self as $id => $credential) {
            if(isset($credential['secret']) && strlen($credential['secret']) > 0) {
                $result[$id] = [
                    'secret_already_defined' => 'The credential secret cannot be updated once it has been defined.'
                ];
            }
        }

        return $result;
    }
}
