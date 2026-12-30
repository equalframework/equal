<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use PhpParser\{Node, NodeTraverser, NodeVisitorAbstract, ParserFactory, NodeFinder, PrettyPrinter};


[$params, $providers] = eQual::announce([
    'description'   => "Translate an entity definition to a PHP file and store it in related package dir.",
    'help'          => "This controller rely on the PHP binary. In order to make them work, sure the PHP binary is present in the PATH.",
    'params'        => [
        'controller' => [
            'type'          => 'string',
            'usage'         => 'orm/entity',
            'description'   => 'Name of the controller.'
            //            'required'      => true
        ],
        'operation' => [
            'type'          => 'string',
            'description'   => 'Operation the controller relates to.',
            'selection'     => [
                'do',
                'get',
                'show'
            ]
        ],
        'payload' => [
            'type'          => 'array',
            'description'   => 'Controller `announce` descriptor.',
            //            'required'      => true
        ]
    ],
    'access'        => [
        'visibility'    => 'protected',
        'groups'        => ['admins']
    ],
    'response'      => [
        'content-type'  => 'text/plain',
        'charset'       => 'UTF-8',
        'accept-origin' => '*'
    ],
    'providers'     => ['context']
]);

/**
 * @var \equal\php\Context $context
 */
['context' => $context] = $providers;

// Create all the object to use for using PhpParser
$parser = (new ParserFactory)->create(ParserFactory::PREFER_PHP7);
$nodeFinder = new NodeFinder;
$traverser = new NodeTraverser;
$prettyPrinter = new PhpParser\PrettyPrinter\Standard;

// Get the parts of the entity string, separated by backslashes
$params['controller'] = str_replace('_', '\\', $params['controller']);
$parts = explode('\\', $params['controller']);

// Get the package name from the first part of the string
$package = array_shift($parts);
// Get the file name from the last part of the string
$filename = array_pop($parts);
// Get the class path from the remaining part
$class_path = implode('/', $parts);
// Get a string representation from the code_php variable, with backslashes escaped
$code_string = str_replace("\\\\", "\\", var_export( $params['payload'], true));
// Create a virtual file holding the default structure, and generate a minimal AST
$ast_temp = $parser->parse("<?php \nlist(\$params, \$providers) = eQual::announce($code_string);");


$announcement = $nodeFinder->findFirstInstanceOf($ast_temp ?? [], Node\Expr\StaticCall::class);
if(!$announcement instanceof Node\Expr\StaticCall) {
    throw new Exception('invalid_controller_announcement', EQ_ERROR_INVALID_PARAM);
}

// Replace the controller announcement with the generated call.
$traverser->addVisitor(
        new class($announcement) extends NodeVisitorAbstract {
            private Node\Expr\StaticCall $announcement;

            public function __construct(Node\Expr\StaticCall $announcement) {
                $this->announcement = $announcement;
            }

            public function leaveNode(Node $node): ?Node\Expr\StaticCall {
                if ($node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name
                    && strcasecmp($node->name->toString(), 'announce') === 0) {
                    return $this->announcement;
                }
                if ($node instanceof Node\Expr\StaticCall && $node->class instanceof Node\Name
                    && strcasecmp($node->class->toString(), 'eQual') === 0 && $node->name instanceof Node\Identifier
                    && strcasecmp($node->name->toString(), 'announce') === 0) {
                    return $this->announcement;
                }
                return null;
            }
        }
    );

// Get the full path of the file
$dir = ['do' => 'actions', 'get' => 'data', 'show' => 'apps'][$params['operation']];
$file = EQ_BASEDIR."/packages/{$package}/{$dir}/{$class_path}/{$filename}.php";

$file = str_replace("//","/",$file);
// Get the code from the original file ...
$code = file_get_contents($file);
// ... and parse it to create an AST
$stmtOriginal = $parser->parse($code);

// Update the AST by using visitors attached to the traverser
$stmtModified = $traverser->traverse($stmtOriginal);
// Pretty print the modified AST ...
$result = $prettyPrinter->prettyPrintFile($stmtModified);

// ... and write back the code to the file
file_put_contents($file, $result);

try {
    // apply coding standards (ecs.php is expected in QN_BASEDIR)
    $command = 'php ./vendor/bin/ecs check "' . str_replace('\\', '/', $file) . '" --fix';

    if(exec($command) === false) {
        throw new Exception('command_failed', EQ_ERROR_UNKNOWN);
    }
}
catch(Exception $e) {
    throw new Exception('unable to beautfy the file', EQ_ERROR_UNKNOWN);
    //trigger_error("PHP::unable to beautify rendered file ($file): ".$e->getMessage(), QN_REPORT_INFO);
}

$result = file_get_contents($file);

$context
    ->httpResponse()
    ->send();
