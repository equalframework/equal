<?php
/**
*    This file is part of the eQual framework.
*    https://github.com/equalframework/equal
*
*    Some Rights Reserved, The eQual Framework, 2010-2026
*    Original Author(s): Cedric Francoys
*    License: GNU LGPL 3 license <http://www.gnu.org/licenses/>
*
*    This program is free software: you can redistribute it and/or modify
*    it under the terms of the GNU Lesser General Public License as published by
*    the Free Software Foundation, either version 3 of the License, or
*    (at your option) any later version.
*
*    This program is distributed in the hope that it will be useful,
*    but WITHOUT ANY WARRANTY; without even the implied warranty of
*    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
*    GNU General Public License for more details.
*
*    You should have received a copy of the GNU Lesser General Public License
*    along with this program. If not, see <http://www.gnu.org/licenses/>.
*/
namespace {
    global $last_context;
    global $constants_schema;

    if(defined('__EQ_LIB')) {
        throw new \RuntimeException('eq_lib_already_loaded');
    }
    define('__EQ_LIB', true);

    /**
     *    All constants required by the core are prefixed with EQ_
     *    (in addition, user might define its own constants following his own formatting rules)
     */

    /**
     * Current version of eQual
     */
    define('EQ_VERSION', '2');

    /**
     * Root directory of current install
     */
    define('EQ_BASEDIR', realpath(dirname(__FILE__)));
    // equivalence for constant names migration
    // #deprecated
    define('QN_BASEDIR', EQ_BASEDIR);


    /**
     * Entity structural flags.
     * Flags define transversal characteristics of a Model and alter
     * framework behaviors such as CRUD exposure, API visibility,
     * or auditing.
     */
    define('EQ_FLAG_SYSTEM',   1);  // entity is part of the framework core or security model and should not be modified by users
    define('EQ_FLAG_PRIVATE',  2);  // entity must not be exposed publicly through generic APIs or external integrations
    define('EQ_FLAG_AUDIT',    8);  // entity changes should be tracked and historized through Log & Change entries

    /**
     * Error codes
     * we use negative values to make it possible to distinguish error codes from object ids
     */
    define('EQ_ERROR_UNKNOWN',             -1);        // something went wrong (check the logs)
    define('EQ_ERROR_MISSING_PARAM',       -2);        // one or more mandatory parameters are missing
    define('EQ_ERROR_INVALID_PARAM',       -4);        // one or more parameters have invalid or incompatible value
    define('EQ_ERROR_SQL',                 -8);        // error while building SQL query or processing it (check that object class matches DB schema)
    define('EQ_ERROR_UNKNOWN_OBJECT',     -16);        // unknown resource (class, object, view, ...)
    define('EQ_ERROR_NOT_ALLOWED',        -32);        // action violates some rule (including UPLOAD_MAX_FILE_SIZE for binary fields) or user don't have required permissions
    define('EQ_ERROR_LOCKED_OBJECT',      -64);        // object is currently locked by another process
    define('EQ_ERROR_CONFLICT_OBJECT',   -128);        // version conflict
    define('EQ_ERROR_INVALID_USER',      -256);        // auth failure
    define('EQ_ERROR_UNKNOWN_SERVICE',   -512);        // server error : missing service
    define('EQ_ERROR_INVALID_CONFIG',   -1024);        // server error : faulty configuration
    // equivalence map for constant names migration
    // #deprecated
    define('QN_ERROR_UNKNOWN',           EQ_ERROR_UNKNOWN);
    define('QN_ERROR_MISSING_PARAM',     EQ_ERROR_MISSING_PARAM);
    define('QN_ERROR_INVALID_PARAM',     EQ_ERROR_INVALID_PARAM);
    define('QN_ERROR_SQL',               EQ_ERROR_SQL);
    define('QN_ERROR_UNKNOWN_OBJECT',    EQ_ERROR_UNKNOWN_OBJECT);
    define('QN_ERROR_NOT_ALLOWED',       EQ_ERROR_NOT_ALLOWED);
    define('QN_ERROR_LOCKED_OBJECT',     EQ_ERROR_LOCKED_OBJECT);
    define('QN_ERROR_CONFLICT_OBJECT',   EQ_ERROR_CONFLICT_OBJECT);
    define('QN_ERROR_INVALID_USER',      EQ_ERROR_INVALID_USER);
    define('QN_ERROR_UNKNOWN_SERVICE',   EQ_ERROR_UNKNOWN_SERVICE);
    define('QN_ERROR_INVALID_CONFIG',    EQ_ERROR_INVALID_CONFIG);


    /**
     * Debugging modes and levels
     */
    // debugging modes
    define('EQ_MODE_PHP',          1);              // low-level logs (code)
    define('EQ_MODE_SQL',          2);              // DB related logs
    define('EQ_MODE_ORM',          4);              // ORM entities & manipulations logs
    define('EQ_MODE_API',          8);              // routes & controllers related logs
    define('EQ_MODE_APP',          16);             // application logic logs
    define('EQ_MODE_AAA',          32);             // authentication, authorization & accounting logs
    define('EQ_MODE_NET',          64);             // network logs (tcp/ip, http)
    // equivalence map for constant names migration
    // #deprecated
    define('QN_MODE_PHP',          EQ_MODE_PHP);
    define('QN_MODE_SQL',          EQ_MODE_SQL);
    define('QN_MODE_ORM',          EQ_MODE_ORM);
    define('QN_MODE_API',          EQ_MODE_API);
    define('QN_MODE_APP',          EQ_MODE_APP);
    define('QN_MODE_AAA',          EQ_MODE_AAA);
    define('QN_MODE_NET',          EQ_MODE_NET);

    // debugging levels
    define('EQ_REPORT_DEBUG',       E_USER_DEPRECATED);     // 16384
    define('EQ_REPORT_INFO',        E_USER_NOTICE);         // 1024
    define('EQ_REPORT_WARNING',     E_USER_WARNING);        // 512
    define('EQ_REPORT_ERROR',       E_USER_ERROR);          // 256
    define('EQ_REPORT_FATAL',       E_ERROR);               // 1
    define('EQ_REPORT_SYSTEM',      0);                     // 0
    // equivalence map for constant names migration
    // #deprecated
    define('QN_REPORT_DEBUG',       EQ_REPORT_DEBUG);
    define('QN_REPORT_INFO',        EQ_REPORT_INFO);
    define('QN_REPORT_WARNING',     EQ_REPORT_WARNING);
    define('QN_REPORT_ERROR',       EQ_REPORT_ERROR);
    define('QN_REPORT_FATAL',       EQ_REPORT_FATAL);
    define('QN_REPORT_SYSTEM',      EQ_REPORT_SYSTEM);

    /**
     * Logs storage directory
     *
     * Note: ensure http service has read/write permissions on this directory
     */
    define('EQ_LOG_STORAGE_DIR', EQ_BASEDIR.'/log');
    define('QN_LOG_STORAGE_DIR', EQ_LOG_STORAGE_DIR);

    // EventHandler will deal with error and debug messages depending on debug source value
    ini_set('html_errors', false);                              // prevent HTML in logs
    ini_set('error_log', QN_LOG_STORAGE_DIR.'/error.log');      // force PHP logs output to specific file


    /**
     * Users & Groups permissions masks
     */
    define('EQ_R_CREATE',    1);
    define('EQ_R_READ',      2);
    define('EQ_R_UPDATE',    4);
    define('EQ_R_DELETE',    8);
    define('EQ_R_MANAGE',   16);
    define('EQ_R_ALL',      31);
    // equivalence map for constant names migration
    // #deprecated
    define('EQ_R_WRITE',        EQ_R_UPDATE);
    define('QN_R_CREATE',       EQ_R_CREATE);
    define('QN_R_READ',         EQ_R_READ);
    define('QN_R_WRITE',        EQ_R_UPDATE);
    define('QN_R_DELETE',       EQ_R_DELETE);
    define('QN_R_MANAGE',       EQ_R_MANAGE);
    define('QN_R_ALL',          EQ_R_ALL);

    /**
     * Built-in Users and Groups
     *
     * Note : make sure that the ids in DB are set and matching these
     */
    define('EQ_GUEST_USER_ID',       0);
    define('EQ_ROOT_USER_ID',        1);
    // equivalence map for constant names migration
    // #deprecated
    define('QN_GUEST_USER_ID',       EQ_GUEST_USER_ID);
    define('QN_ROOT_USER_ID',        EQ_ROOT_USER_ID);

    // default group (all users are members of the default group)
    define('EQ_ROOT_GROUP_ID',       1);
    define('EQ_DEFAULT_GROUP_ID',    2);
    // equivalence map for constant names migration
    // #deprecated
    define('QN_ROOT_GROUP_ID',       EQ_ROOT_GROUP_ID);
    define('QN_DEFAULT_GROUP_ID',    EQ_DEFAULT_GROUP_ID);


    /*
        Error-utility functions (global namespace)
    */

    /**
     * #deprecated - use eq_error_code
     */
    function qn_error_name($error_id) {
        return eq_error_name($error_id);
    }

    /**
     * Mapper from internal error codes to string constants
     */
    function eq_error_name($error_id) {
        switch($error_id) {
            case EQ_ERROR_MISSING_PARAM:    return 'MISSING_PARAM';
            case EQ_ERROR_INVALID_PARAM:    return 'INVALID_PARAM';
            case EQ_ERROR_SQL:              return 'SQL_ERROR';
            case EQ_ERROR_NOT_ALLOWED:      return 'NOT_ALLOWED';
            case EQ_ERROR_UNKNOWN_OBJECT:   return 'UNKNOWN_OBJECT';
            case EQ_ERROR_INVALID_CONFIG:   return 'INVALID_CONFIG';
            case EQ_ERROR_UNKNOWN_SERVICE:  return 'UNKNOWN_SERVICE';
            case EQ_ERROR_LOCKED_OBJECT:    return 'LOCKED_OBJECT';
            case EQ_ERROR_CONFLICT_OBJECT:  return 'CONFLICT_OBJECT';
            case EQ_ERROR_INVALID_USER:     return 'INVALID_CREDENTIALS';
        }
        return 'UNKNOWN_ERROR';
    }

    /**
     * #deprecated - use eq_error_code
     */
    function qn_error_code($error_name) {
        return eq_error_code($error_name);
    }

    /**
     * #deprecated - use eq_error_http
     */
    function qn_error_http($error_id) {
        return eq_error_http($error_id);
    }

    /**
     * Mapper from string constants to internal error codes
     */
    function eq_error_code($error_name) {
        switch($error_name) {
            case 'MISSING_PARAM':       return EQ_ERROR_MISSING_PARAM;
            case 'INVALID_PARAM':       return EQ_ERROR_INVALID_PARAM;
            case 'SQL_ERROR':           return EQ_ERROR_SQL;
            case 'NOT_ALLOWED':         return EQ_ERROR_NOT_ALLOWED;
            case 'UNKNOWN_OBJECT':      return EQ_ERROR_UNKNOWN_OBJECT;
            case 'INVALID_CONFIG':      return EQ_ERROR_INVALID_CONFIG;
            case 'UNKNOWN_SERVICE':     return EQ_ERROR_UNKNOWN_SERVICE;
            case 'LOCKED_OBJECT':       return EQ_ERROR_LOCKED_OBJECT;
            case 'CONFLICT_OBJECT':     return EQ_ERROR_CONFLICT_OBJECT;
            case 'INVALID_CREDENTIALS': return EQ_ERROR_INVALID_USER;
        }
        return EQ_ERROR_UNKNOWN;
    }

    /**
     * Mapper from internal error codes to HTTP codes
     */
    function eq_error_http($error_id) {
        switch($error_id) {
            case 0:                         return 200;
            case QN_ERROR_MISSING_PARAM:    return 400;     // 'Bad Request'            missing data or invalid format for mandatory parameter
            case QN_ERROR_INVALID_PARAM:    return 400;     // (idem)
            case QN_ERROR_SQL:              return 456;     // 'Unrecoverable Error'    an unhandled scenario append and operation could not be performed
            case QN_ERROR_NOT_ALLOWED:      return 403;     // 'Forbidden'              user has not enough privilege to perform requested operation (includes method not allowed-
            case QN_ERROR_UNKNOWN_OBJECT:   return 404;     // 'Not Found'              object or route does not exist
            case QN_ERROR_LOCKED_OBJECT:    return 423;     // 'Locked'                 resource is currently locked
            case QN_ERROR_CONFLICT_OBJECT:  return 409;     // 'Conflict'               version conflict or broken 'unique' rule
            case QN_ERROR_INVALID_USER:     return 401;     // 'Unauthorized'           auth required or auth failure
            // server errors
            case QN_ERROR_UNKNOWN:
            case QN_ERROR_INVALID_CONFIG:   return 500;
            case QN_ERROR_UNKNOWN_SERVICE:  return 503;
        }
        // fallback to 'Internal Server Error': something went wrong (details should be available in the log)
        return 500;
    }

    function eq_debug_code_name($code) {
        switch($code) {
            case QN_REPORT_DEBUG:    return 'DEBUG';
            case QN_REPORT_INFO:     return 'INFO';
            case QN_REPORT_WARNING:  return 'WARNING';
            case QN_REPORT_ERROR:    return 'ERROR';
            case QN_REPORT_FATAL:    return 'FATAL';
            case QN_REPORT_SYSTEM:   return 'SYSTEM';
        }
        return 'UNKNOWN';
    }

    function eq_debug_mode_name($mode) {
        switch($mode) {
            case QN_MODE_PHP:    return 'PHP';
            case QN_MODE_SQL:    return 'SQL';
            case QN_MODE_ORM:    return 'ORM';
            case QN_MODE_API:    return 'API';
            case QN_MODE_APP:    return 'APP';
            case QN_MODE_AAA:    return 'AAA';
            case QN_MODE_NET:    return 'NET';
        }
        return 'UNKNOWN';
    }

    /**
     * Add global system-related constants
     * (which cannot be modified by other scripts)
     */
    $constants_schema = [];
    if(!file_exists(EQ_BASEDIR.'/config/schema.json')) {
        throw new \RuntimeException('missing_config_schema', EQ_ERROR_INVALID_CONFIG);
    }
    else {
        $data = file_get_contents(EQ_BASEDIR.'/config/schema.json');
        if(!($constants_schema = json_decode($data, true))) {
            throw new \RuntimeException('invalid_config_schema', EQ_ERROR_INVALID_CONFIG);
        }

        // pass-1 - process properties defined in config file
        if(file_exists(EQ_BASEDIR.'/config/config.json')) {
            $data = file_get_contents(EQ_BASEDIR.'/config/config.json');
            if(($config = json_decode($data, true))) {
                foreach($config as $property => $value) {
                    config\define($property, $value);
                }
            }
            else {
                throw new \RuntimeException('invalid_config_file', EQ_ERROR_INVALID_CONFIG);
            }
        }
        // pass-2 - process instant properties not present in config
        foreach($constants_schema as $property => $descriptor) {
            if(isset($descriptor['instant']) && $descriptor['instant']) {
                if(!config\defined($property)) {
                    $value = null;
                    if(isset($descriptor['environment'])) {
                        if(($env = getenv($descriptor['environment'])) !== false) {
                            $value = $env;
                        }
                    }
                    // #todo - null value should be accepted as assignment in config.json
                    if(is_null($value) && isset($descriptor['default'])) {
                        $value = $descriptor['default'];
                    }
                    config\define($property, $value);
                }
                config\export($property);
            }
            elseif(!config\defined($property) && isset($descriptor['default'])) {
                config\define($property, $descriptor['default']);
            }
        }
    }
}
namespace config {
    use equal\services\Container;
    use equal\error\Reporter;
    use equal\orm\Field;
    use equal\data\DataConverter;

    /*
     * This section adds some config-utility functions to the 'config' namespace.
     */


    function encrypt($string, $legacy=false) {
        $output = false;
        if(\defined('CIPHER_KEY')) {
            $secret_key = \constant('CIPHER_KEY');
            if(!is_string($secret_key) || strlen($secret_key) !== 64 || !ctype_xdigit($secret_key)) {
                return false;
            }
            if($legacy) {
                $cipher_algo = "AES-256-CBC";
                $key = hash('sha256', $secret_key);
                $iv = substr(implode('', range(0, 12)), 0, openssl_cipher_iv_length($cipher_algo));
                $output = openssl_encrypt($string, $cipher_algo, $key, 0, $iv);
                $output = base64_encode($output);
            }
            else {
                $key = hex2bin($secret_key);
                $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
                $output = base64_encode($nonce . sodium_crypto_secretbox($string, $nonce, $key));
            }
        }
        return $output;
    }

    function decrypt($string, $legacy=false) {
        $output = false;
        if(\defined('CIPHER_KEY')) {
            $secret_key = \constant('CIPHER_KEY');
            if(!is_string($secret_key) || strlen($secret_key) !== 64 || !ctype_xdigit($secret_key)) {
                return false;
            }
            if($legacy) {
                $cipher_algo = "AES-256-CBC";
                $key = hash('sha256', $secret_key);
                $iv = substr(implode('', range(0, 12)), 0, openssl_cipher_iv_length($cipher_algo));
                $output = openssl_decrypt(base64_decode($string), $cipher_algo, $key, 0, $iv);
            }
            else {
                $payload = base64_decode($string, true);
                if($payload !== false && strlen($payload) >= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
                    $key = hex2bin($secret_key);
                    $nonce = substr($payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
                    $ciphertext = substr($payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
                    $output = sodium_crypto_secretbox_open($ciphertext, $nonce, $key);
                }
            }
        }
        return $output;
    }

    /**
     * Adds a parameter to the configuration array
     */
    function define($name, $value) {
        if(!isset($GLOBALS['EQ_CONFIG_ARRAY'])) {
            $GLOBALS['EQ_CONFIG_ARRAY'] = [];
        }
        $GLOBALS['EQ_CONFIG_ARRAY'][$name] = $value;
    }

    /**
     * Checks if a parameter has already been defined
     */
    function defined($name) {
        return \defined($name) || isset($GLOBALS['EQ_CONFIG_ARRAY'][$name]);
    }

    /**
     * Retrieve a configuration parameter as a constant.
     */
    function constant($name, $default=null) {
        return (isset($GLOBALS['EQ_CONFIG_ARRAY'][$name])) ? $GLOBALS['EQ_CONFIG_ARRAY'][$name] : $default;
    }

    /**
     * Register a service by assigning an identifier (name) to a class (stored under `/lib`).
     *
     * This method can be invoked in local config files to register a custom service and/or to override any existing service,
     * and uses the `EQ_SERVICES_POOL` global array which is used by the root container.
     *
     */
    function register($name, $class=null) {
        if(!isset($GLOBALS['EQ_SERVICES_POOL'])) {
            $GLOBALS['EQ_SERVICES_POOL'] = [];
        }
        if(is_array($name)) {
            foreach($name as $service => $class) {
                $GLOBALS['EQ_SERVICES_POOL'][$service] = $class;
            }
        }
        else {
            $GLOBALS['EQ_SERVICES_POOL'][$name] = $class;
        }
    }

    /**
     * Retrieve  a configuration parameter.
     * @deprecated
     */
    function config($name, $default=null) {
        return (isset($GLOBALS['EQ_CONFIG_ARRAY'][$name]))?$GLOBALS['EQ_CONFIG_ARRAY'][$name]:$default;
    }

    /**
     * Exports a property as constant to the global scope.
     */
    function export($property) {
        global $constants_schema;
        // retrieve current value
        $value = constant($property);
        // handle shorthand notations
        if(isset($constants_schema[$property]) && $constants_schema[$property]['type'] == 'integer') {
            // handle binary masks on arbitrary values or pre-defined constants
            if( is_string($value) && (strpos($value, '|') !== false || strpos($value, '&') !== false) ) {
                $extract = function(string $value): int {
                    return array_reduce(
                        preg_split('/\s*\|\s*/', $value),
                        fn($or, $part) => $or | array_reduce(
                            preg_split('/\s*&\s*/', $part),
                            function($and, $name) {
                                $name = trim($name);
                                if(!\defined($name)) {
<<<<<<< HEAD
                                    throw new \RuntimeException('unknown_constant');
=======
                                    throw new \InvalidArgumentException("Unknown constant: $name");
>>>>>>> 86c0d11f3af432602b85dcfbade83675d8ef6019
                                }
                                return $and & \constant($name);
                            },
                            ~0
                        ),
                        0
                    );
                };
                $value = $extract($value);
            }
            else {
                // #memo - this code might be reached before registering autoloader (i.e. for instant settings)
                if (!class_exists('equal\data\DataConverter')) {
                    eQual::loadClass('equal\data\DataConverter');
                }
                $value = DataConverter::convert($value, $constants_schema[$property]['usage'] ?? '');
            }
        }
        // handle encrypted values
        elseif(is_string($value) && substr($value, 0, 7) == 'cipher:') {
            $value = decrypt(substr($value, 7));
        }

        if(!\defined($property)) {
            \define($property, $value);
        }
        else {
            // property $property already declared
        }
    }

    /**
     * Export all parameters declared with `config\define()` function, as constants.
     *
     * After a call to this method, these params will be accessible in global scope.
     * @deprecated
     */
    function export_config() {
        if(isset($GLOBALS['EQ_CONFIG_ARRAY'])) {
            foreach($GLOBALS['EQ_CONFIG_ARRAY'] as $name => $value) {
                if(!\defined($name)) {
                    // handle encrypted values
                    if(is_string($value) && substr($value, 0, 7) == 'cipher:') {
                        $value = decrypt(substr($value, 7));
                    }
                    \define($name, $value);
                }
                unset($GLOBALS['EQ_CONFIG_ARRAY'][$name]);
            }
        }
        $GLOBALS['QN_CONFIG_EXPORTED'] = true;
    }

    /** @var \equal\php\Context */
    $last_context = null;

    class eQual {

        /**
         * Initialize eQual.
         *
         * Adds the library folder to the include path.
         * This is the bootstrap method for setting everything in place.
         *
         * @static
         */
        public static function init() {
            chdir(EQ_BASEDIR.'/');

            // enable inclusion and autoload of external classes
            if(file_exists(EQ_BASEDIR.'/vendor/autoload.php')) {
                include_once(EQ_BASEDIR.'/vendor/autoload.php');
            }

            // register eQual specific class loader
            spl_autoload_register(__NAMESPACE__.'\eQual::loadClass');

            // check service container availability
            if(!is_callable('equal\services\Container::getInstance')) {
                throw new \Exception('eQual::init - Mandatory Container service is missing or cannot be instantiated.', EQ_REPORT_FATAL);
            }
            // instantiate service container
            $container = Container::getInstance();

            // register names for common services and assign default classes
            // (these can be overridden in the `config.json` of invoked package)
            $container->register([
                'access'    => constant('SERVICE_ACCESS_ACCESSCONTROLLER', 'equal\access\AccessController'),
                'adapt'     => constant('SERVICE_DATA_DATAADAPTERPROVIDER', 'equal\data\adapt\DataAdapterProvider'),
                'auth'      => constant('SERVICE_AUTH_AUTHENTICATIONMANAGER', 'equal\auth\AuthenticationManager'),
                'db'        => constant('SERVICE_DB_DBCONNECTOR', 'equal\db\DBConnector'),
                'dispatch'  => 'equal\dispatch\Dispatcher',
                'context'   => 'equal\php\Context',
                'cron'      => constant('SERVICE_CRON_SCHEDULER', 'equal\cron\Scheduler'),
                'log'       => 'equal\log\Logger',
                'orm'       => constant('SERVICE_ORM_OBJECTMANAGER', 'equal\orm\ObjectManager'),
                'report'    => 'equal\error\Reporter',
                'route'     => 'equal\route\Router',
                'setting'   => constant('SERVICE_SETTING_SETTINGMANAGER', 'equal\setting\SettingManager'),
                'validate'  => 'equal\data\DataValidator'
            ]);

            try {
                // make mandatory dependencies available
                $container->get(['report', 'context', 'equal\orm\Collections']);
                // register ORM classes auto-loader
                $om = $container->get('orm');
                spl_autoload_register([$om, 'getModel']);
            }
            catch(\Throwable $e) {
                // fallback to a manual HTTP 503
                http_response_code(503);
                // relay failure to bootstrap caller
                throw new \Exception("missing_mandatory_dependency", EQ_ERROR_UNKNOWN_SERVICE, $e);
            }
        }

        public static function getLastContext() {
            global $last_context;
            return $last_context;
        }

        public static function inject(array $providers) {
            $result = [];
            // retrieve service container
            $container = Container::getInstance();
            // retrieve providers
            foreach($providers as $name) {
                $result[$name] = $container->get($name);
            }
            return $result;
        }

        /**
         * Announce the definition of an operation.
         *
         * Retrieve, adapt and validate expected parameters from the HTTP request and provide requested dependencies.
         * Also ensures that required parameters have been transmitted and sets default values for missing optional params.
         *
         * Accepted types for parameters types are PHP basic types: int, bool, float, string, array
         * Note: un-announced parameters in HTTP request are ignored (dropped)
         *
         * @static
         * @param    array      $announcement    Array holding the description of the script and its parameters.
         * @return   array      parameters and their final values
         * @throws   Exception  raises an exception if: a dependency failed to load, OR a mandatory param is missing OR a param has invalid value
         */
        public static function announce(array $announcement) {
            // 0) init vars
            $result = [];
            $mandatory_params = [];
            // retrieve service container
            $container = Container::getInstance();
            // retrieve required services
            /**
             * @var \equal\php\Context                  $context
             * @var \equal\auth\AuthenticationManager   $auth
             * @var \equal\error\Reporter               $reporter
             */
            [$context, $auth, $reporter] = $container->get(['context', 'auth', 'report']);
            // fetch body and method from HTTP request
            $request = $context->httpRequest();
            $body = (array) $request->body();
            $method = $request->method();
            $response = $context->httpResponse();

            // set Response default Content Type to JSON
            $response->headers()->setContentType('application/json');

            // normalize $announcement array
            if(!isset($announcement['params'])) {
                $announcement['params'] = [];
            }
            if(!is_array($announcement['params'])) {
                throw new \Exception('invalid_params_type', EQ_ERROR_INVALID_CONFIG);
            }

            $operation = $context->get('operation');
            $self_provider_requested = false;
            if(isset($announcement['providers']) && count($announcement['providers'])) {
                foreach($announcement['providers'] as $key => $name) {
                    if($name == 'self') {
                        if(!is_numeric($key)) {
                            throw new \Exception("Provider 'self' does not support custom name mapping", EQ_ERROR_INVALID_CONFIG);
                        }
                        $self_provider_requested = true;
                    }
                }
            }

            if($self_provider_requested) {
                if(!isset($operation['class_name']) || is_null($operation['class_name'])) {
                    throw new \Exception("Controller is not bound to an ORM class", EQ_ERROR_INVALID_CONFIG);
                }
                if(!isset($announcement['params']['id'])) {
                    $announcement['params']['id'] = [
                        'type'           => 'many2one',
                        'foreign_object' => $operation['class_name']
                    ];
                }
                if(!isset($announcement['params']['ids'])) {
                    $announcement['params']['ids'] = [
                        'type'           => 'one2many',
                        'foreign_object' => $operation['class_name']
                    ];
                }
            }

            // handle controller inheritance
            if(isset($announcement['extends']))  {
                // retrieve params from parent controller
                try {
                    $data = \eQual::run($operation['type'], $announcement['extends'], ['announce' => true], false);
                    if(!is_null($data) && isset($data['announcement']['params'])) {
                        $announcement['params'] = array_merge($data['announcement']['params'], $announcement['params']);
                    }
                }
                catch(\Exception $e) {
                    // ignore errors (non existing controller ?)
                }
            }

            // check response headers
            if(isset($announcement['response'])) {
                if(isset($announcement['response']['location']) && !isset($body['announce'])) {
                    header('Location: '.$announcement['response']['location']);
                    exit;
                }
                if(isset($announcement['response']['content-type'])) {
                    $response->headers()->setContentType($announcement['response']['content-type']);
                    $header_accept = $request->getHeader('Accept');
                    // #todo - this is not the right place for that check
                    // the original request might not be relevant for the current context (cascade run() calls)
                    if($header_accept) {
                        $accepted = [];
                        $parts = explode(',', $header_accept);
                        foreach($parts as $part) {
                            $items = explode(';', $part);
                            $accepted[] = trim(reset($items));
                        }
                        // #todo - when should we implement strict check on accepted content type ?
                        if(!in_array($announcement['response']['content-type'], $accepted) && !in_array('*/*', $accepted)) {
                            /*
                            // send "406 Not Acceptable"
                            $response
                                ->status(406)
                                ->send();
                            throw new \Exception('', 0);
                            */
                        }
                    }

                }
                if(isset($announcement['response']['content-disposition'])) {
                    $response->headers()->set('content-disposition', $announcement['response']['content-disposition']);
                }
                if(isset($announcement['response']['charset'])) {
                    $response->headers()->setCharset($announcement['response']['charset']);
                }

                if(isset($announcement['response']['accept-origin'])) {
                    // force param as an array
                    // elements of `accept-origin` are expected to be valid origins (@see https://tools.ietf.org/html/rfc6454#section-7)
                    $announcement['response']['accept-origin'] = (array) $announcement['response']['accept-origin'];
                    // retrieve origin from header
                    $request_origin = $request->header('origin');
                    // `Access-Control-Allow-Origin` must be a single URI (@see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Access-Control-Allow-Origin)
                    // so we check for a list of allowed URI
                    foreach($announcement['response']['accept-origin'] as $origin) {
                        // #todo use a compare method to handle explicit/implicit port notation
                        if(in_array($origin, ['*', $request_origin])) {
                            $response->header('Access-Control-Allow-Origin', $request_origin);
                            break;
                        }
                    }
                    // prevent requests from non-allowed origins (for non-https requests, this can be bypassed by manually setting requests header)
                    if($origin != '*' && $origin != $request_origin) {
                        // raise an exception with error details
                        throw new \Exception('origin_not_allowed', EQ_ERROR_NOT_ALLOWED);
                    }
                    // set headers accordingly to response definition
                    // #todo allow to customize (override) these values
                    $response->header('Access-Control-Allow-Methods', 'GET,POST,PUT,PATCH,DELETE,OPTIONS,HEAD,TRACE');
                    $response->header('Access-Control-Allow-Headers', '*');
                    // expose headers specific to eQual (#memo - mind case-match)
                    // (CORS defaults are: Cache-Control, Content-Language, Content-Length, Content-Type, Expires, Last-Modified, Pragma.)
                    $response->header('Access-Control-Expose-Headers', 'X-Total-Count');
                    $response->header('Access-Control-Allow-Credentials', 'true');
                }
                if(isset($announcement['response']['content-disposition'])) {
                    $response->header('Content-Disposition', $announcement['response']['content-disposition']);
                }

                // handle caching options, if any
                /*
                    Caching is only available for GET methods,
                    and offers support at URL level only (params in body are not considered).
                    Controllers can use cache-vary to tell which elements influence their resulting content.
                    Accepted values for cache-vary array : uri (default), user, origin, body.

                    // #todo export this part of the logic to a cache manager
                */
                if( $method === 'GET'
                    && isset($announcement['response']['cacheable'])
                    && $announcement['response']['cacheable']
                    && !isset($body['announce']) ) {
                    // compute the cache ID
                    // remove 'cache' param from URI, if present
                    $request_id = trim(preg_replace('/&cache=[^&]*&/', '&', $request->uri().'&'), '&');
                    if(isset($announcement['response']['cache-vary'])) {
                        $vary = (array) $announcement['response']['cache-vary'];
                        if(in_array('user', $vary)) {
                            $request_id .= '-'.$auth->userId();
                        }
                        if(in_array('origin', $vary)) {
                            $request_id .= '-'.$request->header('origin');
                        }
                        if(in_array('body', $vary)) {
                            $request_id .= '-'.$request->body();
                        }
                    }
                    $cache_id = md5($request_id);
                    // retrieve related filename
                    $cache_filename = EQ_BASEDIR.'/cache/'.$cache_id;
                    // update context for further processing
                    $context->set('cache', true);
                    $context->set('cache-id', $cache_id);
                    // check if a validity expiration (in seconds) is defined for client-side
                    if(isset($announcement['response']['client-max-age'])) {
                        $context->set('client-max-age', intval($announcement['response']['client-max-age']));
                    }
                    // check if a validity expiration (in seconds) is defined for server-side
                    $serve_from_cache = true;
                    if(isset($announcement['response']['expires'])) {
                        $expires = intval($announcement['response']['expires']);
                        $age = time() - filemtime(realpath($cache_filename));
                        if($age >= $expires) {
                            $reporter->debug("API::expired cache-id {$cache_id}");
                            $serve_from_cache = false;
                        }
                    }
                    // handle manual request for invalidating the cache
                    if(isset($body['cache'])) {
                        if(in_array($body['cache'], [null, false, 0, '0'])) {
                            $reporter->debug("API::manual reset cache-id {$cache_id}");
                            $serve_from_cache = false;
                        }
                        // cache is a reserved parameter: no further process
                        unset($body['cache']);
                    }
                    // request is already present in cache
                    if(file_exists($cache_filename)) {
                        // cache was invalidated: remove related file
                        if(!$serve_from_cache) {
                            $reporter->debug("API::invalidating cache-id {$cache_id}");
                            unlink($cache_filename);
                        }
                        // cache is still valid: serve from cache
                        else {
                            // handle client cache expiry (no change)
                            if($request->header('If-None-Match') == $cache_id) {
                                // send "304 Not Modified"
                                $response
                                    ->status(304)
                                    ->send();
                                throw new \Exception('', 0);
                            }
                            $reporter->debug("API::serving from cache-id {$cache_id}");
                            list($headers, $result) = unserialize(file_get_contents($cache_filename));
                            // build response with cached headers
                            foreach($headers as $header => $value) {
                                // discard unwanted headers
                                if(in_array($header, ['Set-Cookie', 'Refresh'])) {
                                    continue;
                                }
                                $response->header($header, $value);
                            }
                            $response
                                // inject raw body
                                ->body($result, true)
                                // set status and body according to raised exception
                                ->status(200)
                                // send HTTP response
                                ->send();
                            throw new \Exception('', 0);
                        }
                    }
                }
            }

            if(!isset($announcement['access'])) {
                $announcement['access'] = [];
            }

            if( !isset($announcement['access']['visibility'])
                    || !in_array($announcement['access']['visibility'], ['public', 'protected', 'private']) ) {
                $announcement['access']['visibility'] = 'protected';
            }

            // check access restrictions (no restriction for public controller, root user & preflight)
            if($announcement['access']['visibility'] != 'public'
                && php_sapi_name() != 'cli'
                && !isset($body['announce'])
                && $method !== 'OPTIONS'
            ) {
                // private is only allowed in CLI
                if($announcement['access']['visibility'] == 'private') {
                    throw new \Exception('private_operation', EQ_ERROR_NOT_ALLOWED);
                }
                $user_id = $auth->userId();
                // user must be authenticated for protected
                if($user_id <= 0) {
                    throw new \Exception('protected_operation', EQ_ERROR_NOT_ALLOWED);
                }
                // check Security Policies
                /** @var \equal\access\AccessController */
                $access = $container->get('access');
                if(!$access->isRequestCompliant($user_id, $request->getHeaders()->getIpAddress())) {
                    Reporter::errorHandler(EQ_REPORT_SYSTEM, "AAA::".json_encode(['type' => 'policy', 'status' => 'denied']));
                    throw new \Exception("Request rejected by Security Policies", EQ_ERROR_NOT_ALLOWED);
                }
                else {
                    Reporter::errorHandler(EQ_REPORT_SYSTEM, "AAA::".json_encode(['type' => 'policy', 'status' => 'accepted', 'policy_id' => $access->getComplyingPolicyId()]));
                }
                if(isset($announcement['access']['users'])) {
                    // disjunctions on users
                    $current_user_id = $auth->userId();
                    if($current_user_id != EQ_ROOT_USER_ID) {
                        // #todo - add support for checks on login
                        $allowed = false;
                        $users = (array) $announcement['access']['users'];
                        foreach($users as $user_id) {
                            if($user_id == $current_user_id) {
                                $allowed = true;
                                break;
                            }
                        }
                        if(!$allowed) {
                            throw new \Exception('restricted_operation', EQ_ERROR_NOT_ALLOWED);
                        }
                    }
                }
                if(isset($announcement['access']['groups'])) {
                    $current_user_id = $auth->userId();
                    if($current_user_id != EQ_ROOT_USER_ID) {
                        $allowed = $access->hasGroup(EQ_ROOT_GROUP_ID);
                        $groups = (array) $announcement['access']['groups'];
                        foreach($groups as $group) {
                            if($allowed) {
                                break;
                            }
                            if($access->hasGroup($group)) {
                                $allowed = true;
                            }
                        }
                        if(!$allowed) {
                            throw new \Exception('restricted_operation', EQ_ERROR_NOT_ALLOWED);
                        }
                    }
                }
                // Check the effective eQual assurance level calculated from active proofs.
                // Levels 0 to 2 are currently produced; level 3 is reserved.
                // #memo - `auth_level` is kept as a legacy alias for controller announcements
                $required_auth_level = $announcement['access']['level'] ?? $announcement['access']['auth_level'] ?? null;
                if(!is_null($required_auth_level) && $auth->getAuthLevel() < (int) $required_auth_level) {
                    throw new \Exception('insufficient_auth_level', EQ_ERROR_NOT_ALLOWED);
                }
            }

            /** @var \equal\data\adapt\DataAdapterProvider */
            $dap = $container->get('adapt');
            // #todo - use the adapter based on content-type header, if any
            /** @var \equal\data\adapt\DataAdapter */
            $adapter = $dap->get('json');


            // 1) check if all required parameters have been received

            // build mandatory fields array
            foreach($announcement['params'] as $param => $config) {
                if(isset($config['required']) && $config['required']) {
                    $mandatory_params[] = $param;
                }
            }
            // if at least one mandatory param is missing, reply with announcement
            $missing_params = array_values(array_diff($mandatory_params, array_keys($body)));
            if( count($missing_params) || isset($body['announce']) || $method === 'OPTIONS' ) {
                // #memo - we don't remove anything from the schema, so it can be returned as is for the UI
                // (for public and protected controllers this might be considered as security issue as it may reveal a part of the configuration)

                // text/plain output if 'help' is amongst the params and request was made through CLI
                if(php_sapi_name() == 'cli' && isset($body['help'])) {
                    $help = 'Help about ';
                    $help .= strtoupper($operation['type']).' '.$operation['operation']." :\n\n";
                    $help .= "Description:\n";
                    $help .= $announcement["description"]."\n\n";
                    $help .= "Parameters:\n";
                    foreach($announcement['params'] as $name => $info) {
                        $help .= str_pad("--".$name, 20, ' ', STR_PAD_RIGHT);
                        $required = (isset($info['required']))?'(required)':'';
                        $help .= str_pad($required, 12, ' ');
                        $type = $info['type'].( (isset($info['usage']))?' > '.$info['usage']:'');
                        $help .= str_pad($type, 28, ' ');
                        $help .= $info['description']."\n";
                    }
                    $help.= "\nMore Info :\n";
                    foreach($body as $key => $value) {
                        if(isset($announcement['params'][$key])) {
                            $help.= "--".$key." :\n";
                            if(isset($announcement['params'][$key]['help'])) {
                                $help .= '   help: ';
                                $help .= preg_replace("/ {2,}/", str_pad('', 9, ' '), $announcement['params'][$key]['help'])."\n";
                            }
                            if(isset($announcement['params'][$key]['default'])) {
                                $help .= '   default value: ';
                                $help .= json_encode($announcement['params'][$key]['default'], true)."\n";
                            }
                            if(isset($announcement['params'][$key]['selection'])) {
                                $help .= '   selection: ';
                                $help .= json_encode($announcement['params'][$key]['selection'], true)."\n";
                            }
                        }
                    }
                    $response->status(200)
                        ->header('Content-Type', 'text/plain')
                        ->body($help)
                        ->send();
                    throw new \Exception('', 0);
                }

                // add announcement to response body
                if(isset($announcement['params'])) {
                    // default values must be retrieved and adapted to JSON
                    foreach((array) $announcement['params'] as $param => $config) {
                        if(isset($config['default'])) {
                            $f = new Field($config, $param);
                            $default_value = $config['default'];
                            // #memo - array can be used as callable descriptor but are not considered here
                            if( (is_string($default_value) || is_object($default_value)) && is_callable($default_value)) {
                                // either a php function (or a function from the global scope) or a closure object
                                if(is_object($default_value)) {
                                    // $default_value is a closure: inject args from received params
                                    /** @var \ReflectionFunction */
                                    $function = new \ReflectionFunction($default_value);
                                    /** @var \ReflectionParameter[] */
                                    $functionParams = $function->getParameters();
                                    $f_args = [];
                                    foreach($functionParams as $functionParam) {
                                        $f_param = $functionParam->getName();
                                        if(isset($body[$f_param])) {
                                            $f_args[] = $body[$f_param];
                                        }
                                    }
                                    $default_value = $default_value(...$f_args);
                                }
                            }
                            elseif(is_string($default_value) && strpos($default_value, '::')) {
                                list($class_name, $method_name) = explode('::', $default_value);
                                if(method_exists($class_name, $method_name)) {
                                    /** @var \equal\orm\ObjectManager */
                                    $orm = $container->get('orm');
                                    $default_value = $orm->callonce($class_name, $method_name);
                                }
                            }
                            $announcement['params'][$param]['default'] = $adapter->adaptOut($default_value, $f->getUsage());
                        }
                    }
                }
                $response->body(['announcement' => $announcement]);

                // if user asked for the announcement or browser requested fingerprint, set status and header accordingly
                if(isset($body['announce']) || $method === 'OPTIONS') {
                    $response->status(200)
                        // disable browser cache to refresh computed default values
                        ->header('Cache-Control', 'no-store, max-age=0')
                        // default content type and disposition
                        ->header('Content-Type', 'application/json')
                        ->header('Content-Disposition', 'inline')
                        // mandatory headers for CORS validation (OPTIONS request must have Content-Type explicitly set)
                        ->header('Access-Control-Allow-Headers', 'Access-Control-Request-Method, Access-Control-Request-Headers, Origin, Content-Type, Accept, X-Requested-With, Referrer-Policy, Referer, Cookie')
                        //->header('Access-Control-Allow-Headers', '*')
                        ->send();
                    throw new \Exception('', 0);
                }
                // raise an exception with error details
                throw new \Exception(implode(',', $missing_params), EQ_ERROR_MISSING_PARAM);
            }

            if($self_provider_requested && !array_key_exists('id', $body) && !array_key_exists('ids', $body)) {
                $response->body(['announcement' => $announcement]);
                throw new \Exception('no_id_nor_ids', EQ_ERROR_MISSING_PARAM);
            }

            // 2) find any missing parameters

            $allowed_params = array_keys($announcement['params']);
            $unknown_params = array_diff(array_keys($body), $allowed_params);
            foreach($unknown_params as $unknown_param) {
                $reporter->debug("API::dropped unexpected parameter '{$unknown_param}'");
                unset($body[$unknown_param]);
            }
            $missing_params = array_diff($allowed_params, array_intersect($allowed_params, array_keys($body)));

            // 3) build result array and set default values for optional parameters that are missing and for which a default value is defined

            $invalid_params = [];
            foreach($announcement['params'] as $param => $config) {
                // #memo - at some point condition had a clause "|| empty($body[$param])", remember not to alter received data!
                if(in_array($param, $missing_params) && isset($config['default'])) {
                    $default_value = $config['default'];
                    // #memo - array can be used as callable descriptor but are not considered here
                    if( (is_string($default_value) || is_object($default_value)) && is_callable($default_value)) {
                        // either a php function (or a function from the global scope) or a closure object
                        if(is_object($default_value)) {
                            // $default_value is a closure: inject args from received params
                            /** @var \ReflectionFunction */
                            $function = new \ReflectionFunction($default_value);
                            /** @var \ReflectionParameter[] */
                            $functionParams = $function->getParameters();
                            $f_args = [];
                            foreach($functionParams as $functionParam) {
                                $f_param = $functionParam->getName();
                                if(array_key_exists($f_param, $body)) {
                                    $f_args[] = $body[$f_param];
                                }
                                elseif($functionParam->isDefaultValueAvailable()) {
                                    $f_args[] = $functionParam->getDefaultValue();
                                }
                                else {
                                    $f_args[] = null;
                                }
                            }
                            $default_value = $default_value(...$f_args);
                        }
                    }
                    elseif(is_string($default_value) && strpos($default_value, '::')) {
                        list($class_name, $method_name) = explode('::', $default_value);
                        if(method_exists($class_name, $method_name)) {
                            /** @var \equal\orm\ObjectManager */
                            $orm = $container->get('orm');
                            $default_value = $orm->callonce($class_name, $method_name);
                        }
                    }
                    $body[$param] = $default_value;
                }
                if(!array_key_exists($param, $body)) {
                    // ignore optional params without default value (this allows PATCH of objects on specific fields only)
                    // #memo - we must preserve the distinction between a parameter explicitly provided as null and a parameter that was not provided at all
                }
                else {
                    $f = new Field($config, $param);
                    $result[$param] = $adapter->adaptIn($body[$param], $f->getUsage());
                }
            }

            // 4) validate values types and handle optional attributes

            $validator = $container->get('validate');
            foreach($result as $param => $value) {
                $f = new Field($announcement['params'][$param], $param);
                $issues = $validator->checkConstraints($f, $value);
                if(count($issues)) {
                    if(!in_array($param, $mandatory_params)) {
                        // if it has a default value, assign to it
                        if(isset($config['default'])) {
                            $reporter->warning("API::invalid value {$value} for non-mandatory parameter '{$param}' reverted to default '{$config['default']}'");
                            $result[$param] = $config['default'];
                        }
                        else {
                            // otherwise, drop it
                            $reporter->warning("API::dropped invalid non-mandatory parameter '{$param}'");
                            unset($result[$param]);
                        }
                    }
                    else {
                        $invalid_params[$param] = 'broken_constraint';
                    }
                }
            }

            // report received parameters
            $reporter->debug("API::".json_encode([
                        'controller'  => $operation['operation'],
                        'params'      => $result
                    ], JSON_PRETTY_PRINT)
                );

            if(count($invalid_params)) {
                // no feedback about services
                if(isset($announcement['providers'])) {
                    unset($announcement['providers']);
                }
                // no feedback about constants
                if(isset($announcement['constants'])) {
                    unset($announcement['constants']);
                }
                // add announcement to response body
                $response->body(['announcement' => $announcement]);
                foreach($invalid_params as $invalid_param => $error_id) {
                    // raise an exception with error details
                    throw new \Exception(serialize([$invalid_param => [$error_id => "Invalid value {$result[$invalid_param]} for parameter {$invalid_param}."]]), EQ_ERROR_INVALID_PARAM);
                }
            }

            // 5) check for requested providers

            if(isset($announcement['providers']) && count($announcement['providers'])) {
                $providers = [];
                // inject dependencies
                foreach($announcement['providers'] as $key => $name) {
                    if($name == 'self') {
                        /** @var \equal\orm\ObjectManager */
                        $orm = $container->get('orm');
                        $model = $orm->getModel($operation['class_name']);
                        if($model === false) {
                            throw new \Exception("Unknown ORM class {$operation['class_name']}", EQ_ERROR_INVALID_CONFIG);
                        }

                        $ids = [];
                        if(!empty($result['ids'])) {
                            $ids = $result['ids'];
                        }
                        elseif(isset($result['id']) && $result['id'] > 0) {
                            $ids = [$result['id']];
                        }
                        $providers['self'] = $operation['class_name']::ids($ids);
                        continue;
                    }
                    // handle custom name mapping
                    if(!is_numeric($key)) {
                        $container->register($key, $name);
                        $name = $key;
                    }
                    $providers[$name] = $container->get($name);
                }
                // set result as an array holding params and providers
                $result = [$result, $providers];
            }

            // 6) check for requested constants

            if(isset($announcement['constants']) && count($announcement['constants'])) {
                // inject dependencies
                foreach($announcement['constants'] as $name) {
                    if(defined($name) && !\defined($name)) {
                        $value = constant($name);
                        export($name, $value);
                    }
                    if(!\defined($name)) {
                        throw new \Exception("Requested constant {$name} is missing from configuration", EQ_ERROR_INVALID_CONFIG);
                    }
                }
            }

            return $result;
        }

        public static function constant($name) {
            if(defined($name)) {
                return constant($name);
            }
            if(\defined($name)) {
                return \constant($name);
            }
            return null;
        }

        /**
         * Execute a given operation.
         *
         * This method stacks the context, sets URI and body according to arguments, and calls the targeted script.
         * In case the operation is not defined, a QN_ERROR_UNKNOWN_OBJECT error is raised (HTTP 404)
         *
         * @param string    $type           Type of operation to run ('do', 'get', 'show')
         * @param string    $operation      Path of the operation to run (e.g. 'core_model_collect')
         * @param array     $body           Payload to relay to the controller (associative array mapping params with their values).
         * @param boolean   $root           Flag to run the operation using the first (root) context (following contexts are stacked and their output is buffered).
         *
         * @example run('get', 'model_read', ['entity' => 'core\Group', 'id'=> 1]);
         */
        public static function run($type, $operation, $body=[], $root=false) {
            global $last_context;
            /** @var \equal\services\Container */
            $container = Container::getInstance();
            /** @var \equal\error\Reporter */
            $reporter = $container->get('report');

            $reporter->info('API::'.json_encode([
                        'type'      =>  $type,
                        'operation' => $operation
                  ], JSON_PRETTY_PRINT)
                );

            $result = '';
            $resolved = [
                'type'       => $type,       // 'do', 'get' or 'show'
                'operation'  => null,        // {package}_{script-path}
                'visibility' => 'public',    // 'public', 'protected', or 'private'
                'package'    => null,        // {package}
                'script'     => null,        // {path/to/script.php}
                'class_name' => null         // ORM class name inferred from controller path, if any
            ];
            // define valid operations specifications
            $operations = [
                'do'    => ['kind' => 'ACTION_HANDLER', 'dir' => 'actions'],    // do something server-side
                'get'   => ['kind' => 'DATA_PROVIDER',  'dir' => 'data'   ],    // return some data
                'show'  => ['kind' => 'APPLICATION',    'dir' => 'apps'   ]     // output rendering information (UI)
            ];

            if(!$root) {
                $context_orig = $container->get('context');
                // stack original container register
                $register = $container->register();
                // stack original context (request and response sub-objects are cloned as well)
                /** @var \equal\php\Context */
                $context = clone $context_orig;
                // make new context service as the one to be returned when requested by global services
                $container->set('context', $context);
            }
            else {
                /** @var \equal\php\Context */
                $context = $container->get('context');
            }

            $getOperationOutput = function($script) use($context) {
                ob_start();
                try {
                    include($script);
                }
                catch(\Throwable $e) {
                    // exceptions with code 0 are used as explicit process halt with no error
                    if($e->getCode() != 0) {
                        throw $e;
                    }
                }
                finally {
                    $output = ob_get_clean();
                }
                return $output;
            };

            /** @var \equal\http\HttpRequest */
            $request = $context->httpRequest();
            $request->body($body);

            $operation = explode(':', $operation);
            if(count($operation) > 1) {
                $visibility = array_shift($operation);
                if($visibility == 'private') {
                    $resolved['visibility'] = $visibility;
                }
            }
            $resolved['operation'] = $operation[0];
            $parts = explode('_', $resolved['operation']);
            if(count($parts) > 0) {
                // use first part as package name
                $resolved['package'] = array_shift($parts);
                // use remaining parts to build script path
                if(count($parts) > 0) {
                    $resolved['script'] = implode('/', $parts).'.php';
                }
            }

            // load package custom configuration, if any
            if(!is_null($resolved['package']) && is_file(EQ_BASEDIR.'/packages/'.$resolved['package'].'/config.json')) {
                $data = file_get_contents(EQ_BASEDIR.'/packages/'.$resolved['package'].'/config.json');
                if(($config = json_decode($data, true))) {
                    foreach($config as $property => $value) {
                        \config\define($property, $value);
                    }
                }
                else {
                    die('Invalid config file in package '.$resolved['package'].'.');
                }
            }
            // if no request is specified, if possible set DEFAULT_PACKAGE/DEFAULT_APP as requested script
            if(is_null($resolved['type'])) {
                if(is_null($resolved['package'])) {
                    // send 404 HTTP response
                    throw new \Exception("no_default_package", EQ_ERROR_UNKNOWN_OBJECT);
                }
                if(defined('DEFAULT_APP')) {
                    $resolved['type'] = 'show';
                    $resolved['script'] = constant('DEFAULT_APP').'.php';
                    // maintain current URI consistency
                    $request->uri()->set('show', $resolved['package'].'_'.constant('DEFAULT_APP'));
                }
                else {
                    throw new \Exception("No default app for package {$resolved['package']}", EQ_ERROR_UNKNOWN_OBJECT);
                }
            }
            // include resolved script, if any
            if(isset($operations[$resolved['type']])) {
                $operation_conf = $operations[$resolved['type']];
                if(in_array($resolved['type'], ['do', 'get']) && !empty($resolved['script'])) {
                    $script_dir = dirname(str_replace('\\', '/', $resolved['script']));
                    if($script_dir != '.') {
                        $class_parts = explode('/', $script_dir);
                        $class = end($class_parts);
                        if(strlen($class) && ctype_upper(substr($class, 0, 1))) {
                            $resolved['class_name'] = $resolved['package'].'\\'.implode('\\', $class_parts);
                        }
                    }
                }
                // normalize: remove operation parameter from request body, if any
                if($request->get($resolved['type']) == $resolved['operation']) {
                    $request->del($resolved['type']);
                }
                // store current operation into context
                $context->set('operation', $resolved);
                // if no app is specified, use the default app (if any)
                if(empty($resolved['script']) && defined('DEFAULT_APP')) {
                    $resolved['script'] = constant('DEFAULT_APP').'.php';
                }
                $filename = EQ_BASEDIR.'/packages/'.$resolved['package'].'/'.$operation_conf['dir'].'/'.$resolved['script'];
                if(!is_file($filename)) {
                    // always try to fallback to core package (for short syntax calls)
                    $filename = EQ_BASEDIR.'/packages/core/'.$operation_conf['dir'].'/'.$resolved['package'].'/'.$resolved['script'];
                    if(!is_file($filename)) {
                        $filename = EQ_BASEDIR.'/packages/core/'.$operation_conf['dir'].'/'.$resolved['package'].'.php';
                        if(!is_file($filename)) {
                            throw new \Exception("Unknown {$operation_conf['kind']} ({$resolved['type']}) {$resolved['operation']} ({$resolved['script']})", EQ_ERROR_UNKNOWN_OBJECT);
                        }
                    }
                }

                // force timezone to UTC
                // #memo - this prevents being impacted by timezone and daylight saving offsets
                // #memo - DBMS is expected to store dates in UTC as well
                date_default_timezone_set('UTC');

                if(!$root) {
                    // include and execute requested script
                    $result = $getOperationOutput($filename);
                }
                else {
                    // handle output buffering
                    ob_start();
                    try {
                        include($filename);
                    }
                    catch(\Throwable $e) {
                        if($e instanceof \Exception && $e->getCode() == 0) {
                            // Forward the response already sent by the controller.
                            ob_end_flush();
                        }
                        else {
                            ob_end_clean();
                        }
                        throw $e;
                    }
                    $result = ob_get_clean();
                    // cache output result, if requested (@see announce() method)
                    if($context->get('cache')) {
                        $cache_id = $context->get('cache-id');
                        if( ($max_age = $context->get('client-max-age')) ) {
                            $context->httpResponse()->header('Cache-Control', "max-age={$max_age}");
                        }
                        $context->httpResponse()->header('Etag', $cache_id);
                        $headers = $context->httpResponse()->headers()->toArray();
                        file_put_contents(EQ_BASEDIR.'/cache/'.$cache_id, serialize([$headers, $result]));
                        $reporter->debug("API::stored cache-id {$cache_id}");
                    }
                }
                trigger_error("API::result for {$resolved['type']}:{$resolved['operation']}: $result", QN_REPORT_DEBUG);
            }

            // restore context
            if(!$root) {
                $last_context = $context;
                // restore original context
                if(isset($context_orig)) {
                    $container->set('context', $context_orig);
                    // restore original HTTP Response headers
                    // #memo - this is mandatory for integration with other frameworks (i.e. WP) while calling `run()` when (some) headers have already been set
                    $headers_orig = $context_orig->getHttpResponse()->getHeaders(true);
                    if(is_array($headers_orig) && count($headers_orig)) {
                        header_remove();
                        foreach($headers_orig as $header => $value) {
                            header($header.': '.$value);
                        }
                    }
                }
                // restore container register
                if(isset($register)) {
                    $container->register($register);
                }
            }

            return $result;
        }


        /**
         * Load a given class.
         *
         * @static
         * @param   string    $class_name    in case the actual name of the class differs from the class file name (which may be the case when using namespaces)
         * @return  bool
         *
         * @example loadClass('equal\db\DBConnection');
         */
        public static function loadClass($class_name) {
            $result = false;
            if(class_exists($class_name, false) || isset($GLOBALS['eQual_loading_classes'][$class_name])) {
                // class is already loaded or being loaded
                $result = true;
            }
            else {
                // mark class as being loaded
                $GLOBALS['eQual_loading_classes'][$class_name] = true;
                $file_path = EQ_BASEDIR.'/lib/'.str_replace('\\', '/', $class_name);
                // use 'class.php' extension
                if(file_exists($file_path.'.class.php')) {
                    $result = include_once $file_path.'.class.php';
                }
                // Fallback to simple php extension
                elseif(file_exists($file_path.'.php')) {
                    $result = include_once $file_path.'.php';
                }
                else {
                    // give up an relay to next registered loader, if any
                }
                // set class as fully loaded
                unset($GLOBALS['eQual_loading_classes'][$class_name]);
            }
            return $result;
        }

    }

    // bootstrap eQual
    eQual::init();
}
namespace {

    /**
     * inject standalone functions into global scope (to allow using methods without scope resolution notation)
     */
    function run(string $type, string $operation, array $body=[], $root=false) {
        return config\eQual::run($type, $operation, $body, $root);
    }

    function announce(array $announcement) {
        return config\eQual::announce($announcement);
    }

    /*
    function inject(array $providers) {
        return config\eQual::inject($providers);
    }
    */

    class eQual {
        // expose static methods
        /*
        public static function __callStatic($name, $arguments) {
            return call_user_func_array('config\eQual::'.$name, $arguments);
        }
        */

        /**
         * Call run, then returns it result or raises/relay an Exception if an error occurs.
         * (So it can be used with the global exceptions logic or with local try/catch blocks.)
         *
         * @param string    $type           Type of operation to run ('do', 'get', 'show')
         * @param string    $controller     Path of the controller to run (e.g. 'core_model_collect')
         * @param array     $body           Payload to relay to the controller (associative array).
         * @param boolean   $root           Flag to run the controller as a first (root) call (following calls are stacked).
         *
         * @return  mixed        Result of the call, according to the controller response.
         * @throws  Exception    In cas of error, an exception is raised relaying the error code and the message of the error.
         */
        public static function run($type, $controller, $body=[], $root=false, $raw=false) {

            $result = config\eQual::run($type, $controller, $body, $root);

            if($raw) {
                return $result;
            }

            $announce = config\eQual::run($type, $controller, ['announce' => true], false);
            $announcement = json_decode($announce, true);

            if(!isset($announcement['announcement']['response']['content-type']) || $announcement['announcement']['response']['content-type'] !== 'application/json') {
                return $result;
            }

            $data = @json_decode($result, true);

            // invalid JSON: return raw response
            if(is_null($data)) {
                return $result;
            }

            // #memo - this shouldn't be necessary: if an Exception is raised in a controller this code is skipped anyway
            /*
            if(isset($data['errors'])) {
                // raise an exception with first returned error code
                foreach($data['errors'] as $name => $message) {
                    if(is_array($message)) {
                        $message = serialize($message);
                    }
                    throw new \Exception($message, qn_error_code($name));
                }
            }
            */

            // #todo - adapt values if controller has a response schema

            return $data;
        }

        public static function constant($name) {
            return config\eQual::constant($name);
        }

        public static function announce(array $announcement) {
            return config\eQual::announce($announcement);
        }

        public static function inject(array $providers) {
            return config\eQual::inject($providers);
        }

        public static function get_last_context() {
            return config\eQual::getLastContext();
        }
    }

}
