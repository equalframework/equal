<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\cron;

use equal\organic\Service;
use equal\services\Container;


class Scheduler extends Service {


    /**
     * This method cannot be called directly (should be invoked through Singleton::getInstance)
     * @phpstan-ignore constructor.unusedParameter (kept for service-container compatibility)
     */
    protected function __construct(Container $container) {
    }

    public static function constants() {
        return ['MEM_FREE_LIMIT', 'TASK_EXECUTION_TIMEOUT'];
    }

    protected static function computeAvailableMemory() {
        $memory = 0;
        if(strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $cmd = 'powershell -Command "(Get-CimInstance Win32_OperatingSystem).FreePhysicalMemory"';
            $output = shell_exec($cmd);
            $memory = ((int) trim($output)) * 1024;
        }
        else {
            $meminfo = @file_get_contents('/proc/meminfo');
            if($meminfo !== false) {
                preg_match('/MemAvailable:\s+(\d+)/', $meminfo, $matches);
                $memory = isset($matches[1]) ? intval($matches[1]) : 0;
            }
        }
        return $memory * 1000;
    }

    /**
     * Checks if a system process exists.
     *
     * @return bool|null Returns null when the current platform cannot check the PID.
     */
    protected static function computeProcessPresence($pid) {
        if($pid <= 0) {
            return false;
        }

        if(function_exists('posix_kill')) {
            if(@posix_kill($pid, 0)) {
                return true;
            }

            $eperm = defined('POSIX_EPERM') ? constant('POSIX_EPERM') : 1;
            return function_exists('posix_get_last_error') && posix_get_last_error() === $eperm;
        }

        return null;
    }

    /**
     * Runs a batch of scheduled tasks.
     *
     * At each call we check all active tasks and execute the ones having the `moment` field (timestamp) overdue.
     * For recurring tasks we update the moment field to the next time, according to repeat axis and repeat step.
     * Non-recurring tasks are deleted once they've been run.
     * #memo - The Scheduler service always operates as root user.
     *
     * @param   int[]   $tasks_ids    (optional) Array of identifiers of specific tasks to run.
     *
     */
    public function run($tasks_ids=[]) {
        $orm = $this->container->get('orm');

        $tasks_ids = (array) $tasks_ids;
        $selected_tasks_ids = $tasks_ids;
        $now = time();

        if(!count($tasks_ids)) {
            // no specific task is requested, fetch all active tasks that are candidates to execution (limit to max 10 tasks per batch)
            $selected_tasks_ids = $orm->search('core\Task', [
                    // #memo - we need to select all active tasks (recurring or not)
                    ['is_active', '=', true],
                    ['status', '=', 'idle'],
                    ['moment', '<=', $now]
                ], ['moment' => 'asc'], 0, 10);
        }

        // handle erroneous `running` tasks, if any (marked as running while not, due to unexpected end of parent process)
        $running_tasks_ids = $orm->search('core\Task', [['status', '=', 'running']]);
        $res = $orm->read('core\Task', $running_tasks_ids, ['last_run', 'pid']);
        if(is_array($res)) {
            foreach($res as $task_id => $task) {
                $pid_exists = self::computeProcessPresence($task['pid']);
                if($pid_exists === false || $now - $task['last_run'] > constant('TASK_EXECUTION_TIMEOUT')) {
                    $orm->update('core\Task', $task_id, ['status' => 'idle']);
                }
            }
        }

        if(is_array($selected_tasks_ids) && count($selected_tasks_ids)) {

            // do not run the task if current available memory is below MEM_FREE_LIMIT
            $mem_available = self::computeAvailableMemory();
            // allow 10% tolerance below limit
            $tolerance_ratio = 0.1;
            $threshold = constant('MEM_FREE_LIMIT') * (1 - $tolerance_ratio);

            if($mem_available <= $threshold) {
                trigger_error(
                    "PHP::Ignoring scheduler batch because free memory is below tolerated threshold (" .
                    number_format($mem_available, 0, '.', ' ') . " < " . number_format($threshold, 0, '.', ' ') . ", limit=" . number_format(constant('MEM_FREE_LIMIT'), 0, '.', ' ') . ")",
                    EQ_REPORT_WARNING
                );
                return;
            }
            // if an exclusive task is already running, ignore current batch
            $running_tasks_ids = $orm->search('core\Task', [['status', '=', 'running'], ['is_exclusive', '=', true]]);
            if(is_array($running_tasks_ids) && count($running_tasks_ids)) {
                trigger_error("PHP::Ignoring scheduler batch because at least one exclusive task is already running (running tasks ".implode(',', $running_tasks_ids).")", EQ_REPORT_INFO);
                return;
            }
            foreach($selected_tasks_ids as $tid) {
                // #memo - reading is done just before processing, to make sure to get up-to-date values (tasks might have been updated by another process)
                $tasks = $orm->read('core\Task', $tid, ['id', 'moment', 'status', 'is_exclusive', 'is_recurring', 'repeat_axis', 'repeat_step', 'after_execution', 'controller', 'params']);
                if(!is_array($tasks) || !count($tasks)) {
                    continue;
                }
                $task = reset($tasks);
                // prevent simultaneous execution of a same task
                if($task['status'] != 'idle') {
                    trigger_error("PHP::Ignoring execution of a task that is already running [{$task['id']}] - [{$task['controller']}]", EQ_REPORT_INFO);
                    continue;
                }
                // prevent concurrent execution for exclusive tasks
                if($task['is_exclusive']) {
                    $running_tasks_ids = $orm->search('core\Task', ['status', '=', 'running']);
                    if(is_array($running_tasks_ids) && count($running_tasks_ids)) {
                        trigger_error("PHP::Ignoring execution of task that is exclusive [{$task['id']}] - [{$task['controller']}] (running tasks ".implode(',', $running_tasks_ids).")", EQ_REPORT_INFO);
                        continue;
                    }
                }
                // if due time has passed or if specific tasks_ids are given, execute the task
                if($task['moment'] <= $now || count($tasks_ids) > 0) {
                    // mark the task as running and update last_run
                    $orm->update('core\Task', $tid, ['status' => 'running', 'last_run' => $now, 'pid' => getmypid()]);
                    // if no specific tasks_ids are given, update each task
                    if(!count($tasks_ids)) {
                        // #memo - we must start by updating the task : some controllers might run for a duration longer than the remaining time before the next `run()` call
                        if($task['is_recurring']) {
                            $moment = $task['moment'];
                            while($moment < $now) {
                                $moment = strtotime("+{$task['repeat_step']} {$task['repeat_axis']}", $moment);
                            }
                            $orm->update('core\Task', $tid, ['moment' => $moment]);
                        }
                        else {
                            // delete or de-activate task according to `after_execution` property
                            if($task['after_execution'] == 'delete') {
                                $orm->delete('core\Task', $tid, false);
                            }
                            elseif($task['after_execution'] == 'disable') {
                                $orm->update('core\Task', $tid, ['is_active' => false]);
                            }
                            else {
                                // keep task as is (non-recurring)
                            }
                        }
                    }
                    list($status, $log) = ['success', ''];
                    try {
                        $body = [];
                        if($task['params']) {
                            $json = json_decode($task['params'], true);
                            if(is_array($json)) {
                                $body = $json;
                            }
                        }
                        // run the task
                        $data = \eQual::run('do', $task['controller'], $body, true);
	                    $log = (string) json_encode($data, JSON_PRETTY_PRINT);
                    }
                    catch(\Exception $e) {
                        // error occurred during execution
                        if($e->getCode() !== 0) {
                            $status = 'error';
                            trigger_error("PHP::Error while running scheduled job [{$task['id']}]: ".$e->getMessage(), EQ_REPORT_ERROR);
                        }
                        $msg = $e->getMessage();
                        $data = @unserialize($msg);
                        if(is_array($data)) {
                            $data = json_encode($data, JSON_PRETTY_PRINT);
                        }
                        $log = ($data) ? $data : $msg;
                    }
                    $max_len = 65000;
                    $log_text = "<pre>{$log}</pre>";

                    if(strlen($log_text) > $max_len) {
                        $log = substr($log, 0, $max_len - 100);
                        $log_text = "<pre>{$log}</pre>";
                    }
                    // create a new TaskLog holding result
                    $orm->create('core\TaskLog', ['task_id' => $tid, 'status' => $status, 'log' => $log_text]);
                    // mark the task as idle (so it can be executed again)
                    $orm->update('core\Task', $tid, ['status' => 'idle']);
                }
            }
        }
    }

    /**
     * Schedules a new task.
     * #memo - Scheduler always operates as root user.
     *
     * @param   string    $name         Name of the task to schedule, to ease task identification.
     * @param   integer   $moment       Timestamp of the moment of the first execution.
     * @param   string    $controller   Controller to invoke, with package notation.
     * @param   array     $params       The params associative array to relay to the controller.
     * @param   boolean   $recurring    Flag to mark the task as recurring.
     * @param   string    $repeat_axis  Basis for the repetition steps.
     * @param   integer   $repeat_step  Number of steps between executions.
     * @param   boolean   $is_exclusive Flag to prevent concurrent execution with other tasks.
     */
    public function schedule($name, $moment, $controller, $params, $recurring=false, $repeat_axis='day', $repeat_step=1, $is_exclusive=false) {
        $orm = $this->container->get('orm');
        trigger_error("PHP::Scheduling job", EQ_REPORT_INFO);

        return $orm->create('core\Task', [
            'name'          => $name,
            'moment'        => $moment,
            'controller'    => $controller,
            'params'        => json_encode($params),
            'is_recurring'  => $recurring,
            'repeat_axis'   => $repeat_axis,
            'repeat_step'   => $repeat_step,
            'is_exclusive'  => $is_exclusive
        ]);
    }

    /**
     * Cancels a scheduled task (by deleting it).
     * #memo - Scheduler always operates as root user.
     *
     * @param   string    $name         Name of the task to cancel.
     */
    public function cancel($name) {
        $orm = $this->container->get('orm');
        $tasks_ids = $orm->search('core\Task', ['name', '=', $name]);
        if(is_array($tasks_ids) && count($tasks_ids)) {
            return $orm->remove('core\Task', $tasks_ids);
        }
        return EQ_ERROR_UNKNOWN_OBJECT;
    }

}
