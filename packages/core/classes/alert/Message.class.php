<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/
namespace core\alert;

use equal\orm\Model;

class Message extends Model {

    public static function getColumns() {
        return [
            'object_class' => [
                'type'              => 'string',
                'usage'             => 'text/plain:128',
                'description'       => "Class of entity targeted by the notification."
            ],

            'object_id' => [
                'type'              => 'integer',
                'description'       => "Identifier of the targeted object (of given class)."
            ],

            'object_link' => [
                'type'              => 'computed',
                'result_type'       => 'string',
                'usage'             => 'uri/url',
                'function'          => 'calcObjectLink',
                'description'       => "Link to the targeted entity.",
                'store'             => true
            ],

            'message_model_id' => [
                'type'              => 'many2one',
                'foreign_object'    => 'core\alert\MessageModel',
                'description'       => "Identifier of the targeted model.",
                'required'          => true
            ],

            'values' => [
                'type'              => 'string',
                'usage'             => 'text/json',
                'description'       => 'Values associated with the message.',
                'help'              => "JSON object containing values for variables referenced by the message model.",
            ],

            'label' => [
                'type'              => 'computed',
                'result_type'       => 'string',
                'description'       => "Short name of the message model.",
                'function'          => 'calcLabel',
                'store'             => true,
                'multilang'         => true
            ],

            'description' => [
                'type'              => 'computed',
                'result_type'       => 'string',
                'description'       => "Description of the meaning of the message.",
                'function'          => 'calcDescription',
                'store'             => true,
                'multilang'         => true
            ],

            'log' => [
                'type'              => 'string',
                'usage'             => 'text/plain',
                'description'       => "Arbitrary text containing additional details.",
                'help'              => "The log is meant to provide extra information about the meaning of the message and contains specific notes and object references relating to the context of the alert.",
            ],

            'severity' => [
                'type'              => 'string',
                'selection'         => [
                    'notice',           // weight = 1, might lead to a warning
                    'warning',          // weight = 2, might be important, might require an action
                    'important',        // weight = 3, requires an action
                    'error'             // weight = 4, requires immediate fix
                ],
                'description'       => "Importance of the notification."
            ],

            'controller' => [
                'type'              => 'string',
                'description'       => 'Action controller invoked by the message.'
            ],

            'params' => [
                'type'              => 'string',
                'description'       => "JSON object holding the parameters to relay to the controller.",
                'default'           => ''
            ],

            'links' => [
                'type'              => 'string',
                'description'       => 'JSON list of Markdown links related to the message.',
                'default'           => ''
            ],

            // #memo
            // priority = age / 10 * weight

            'user_id' => [
                'type'              => 'many2one',
                'foreign_object'    => 'core\User',
                'description'       => 'User recipient of the message, if any.'
            ],

            'group_id' => [
                'type'              => 'many2one',
                'foreign_object'    => 'core\Group',
                'description'       => 'Group recipient of the message, if any.'
            ]

        ];
    }

    protected static function calcObjectLink($self, $orm) {
        $result = [];
        $self->read(['object_class', 'object_id']);
        foreach($self as $id => $message) {
            $model = $orm->getModel($message['object_class']);
            $result[$id] = str_replace('object.id', $message['object_id'], $model->getLink());
        }

        return $result;
    }

    protected static function calcLabel($self) {
        $result = [];
        $self->read(['values', 'message_model_id' => ['label', 'variables']]);
        foreach($self as $id => $message) {
            $label = $message['message_model_id']['label'];
            if(!empty($message['values']) && !empty($message['message_model_id']['variables'])) {
                $values = json_decode($message['values'] ?? '', true);
                $variables = json_decode($message['message_model_id']['variables'] ?? '', true);
                if(is_array($values)) {
                    foreach($variables as $var) {
                        if(array_key_exists($var, $values)) {
                            $label = str_replace('{'.$var.'}', (string) $values[$var], $label);
                        }
                    }
                }
            }

            $result[$id] = $label;
        }

        return $result;
    }

    protected static function calcDescription($self) {
        $result = [];
        $self->read(['values', 'message_model_id' => ['description', 'variables']]);
        foreach($self as $id => $message) {
            $description = $message['message_model_id']['description'];
            if(!empty($message['values']) && !empty($message['message_model_id']['variables'])) {
                $values = json_decode($message['values'] ?? '', true);
                $variables = json_decode($message['message_model_id']['variables'] ?? '', true);
                if(is_array($values)) {
                    foreach($variables as $var) {
                        if(array_key_exists($var, $values)) {
                            $description = str_replace('{'.$var.'}', (string) $values[$var], $description);
                        }
                    }
                }
            }

            $result[$id] = $description;
        }

        return $result;
    }

    public static function getUniqueKeys(): array {
        return [
            ['object_class', 'object_id', 'message_model_id']
        ];
    }
}
