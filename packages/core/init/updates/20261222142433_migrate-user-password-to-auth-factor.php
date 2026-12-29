<?php

use core\security\factor\Password;
use equal\services\Container;

$db = Container::getInstance()->get('db')->connect();

if(!$db) {
    throw new Exception('missing_database', EQ_ERROR_INVALID_CONFIG);
}

$users = [];
$users_result = $db->getRecords('core_user', ['id', 'state', 'deleted', 'password']);
while($user = $db->fetchArray($users_result)) {
    $users[$user['id']] = $user;
}

$now = time();

foreach($users as $id => $user) {
    if(empty($user['password'])) {
        continue;
    }

    $factor = Password::create([
            'deleted'       => $user['deleted'],
            'state'         => $user['state'] === 'archived' ? 'archive' : $user['state'],
            'user_id'       => $id,
            'password_hash' => $user['password'],
            'label'         => 'Password'
        ])
        ->first();

    Password::id($factor['id'])->transition('activate');
}

// $db->sendQuery('ALTER TABLE core_user DROP COLUMN password;');
