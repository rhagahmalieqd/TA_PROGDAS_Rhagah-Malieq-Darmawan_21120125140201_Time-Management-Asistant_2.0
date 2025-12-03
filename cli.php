<?php
/**
 * CLI entry for Time Management Assistant
 */

require_once __DIR__ . '/functions.php';

if (php_sapi_name() !== 'cli') {
    echo "This file is for CLI usage only.\n";
    exit(1);
}

$params = [];
global $argv;

foreach ($argv as $index => $arg) {
    if ($index === 0) {
        continue;
    }
    if (str_contains($arg, '=')) {
        [$key, $value] = explode('=', $arg, 2);
        $params[$key]  = $value;
    }
}

$action = $params['action'] ?? 'list';
$tasks  = loadTasks();
$tasks  = autoCompleteOverdueTasks($tasks);

switch ($action) {
    case 'add':
        $title       = $params['title'] ?? '';
        $description = $params['description'] ?? '';
        $priority    = $params['priority'] ?? 'medium';
        $deadline    = $params['deadline'] ?? null;
        // optional image path from CLI (just stored as string, no upload)
        $imagePath   = $params['image'] ?? null;

        if ($title === '') {
            echo "Title is required.\n";
            exit(1);
        }

        echo addTask($title, $description, $priority, $deadline, $imagePath) . PHP_EOL;
        break;

    case 'done':
        if (empty($params['id'])) {
            echo "id is required.\n";
            exit(1);
        }
        echo markTaskDone((int)$params['id']) . PHP_EOL;
        break;

    case 'delete':
        if (empty($params['id'])) {
            echo "id is required.\n";
            exit(1);
        }
        echo deleteTask((int)$params['id']) . PHP_EOL;
        break;

    case 'suggest':
        $tasks = loadTasks();
        $tasks = autoCompleteOverdueTasks($tasks);
        $next  = suggestNextTask($tasks);

        if ($next === null) {
            echo "No pending tasks. You're all done!\n";
        } else {
            echo "Suggested next task:\n";
            echo "ID: {$next['id']}\n";
            echo "Title: {$next['title']}\n";
            echo "Priority: {$next['priority']}\n";
            echo "Deadline: " . ($next['deadline'] ?? '-') . "\n";
            echo "Description: {$next['description']}\n";
            if (!empty($next['image'])) {
                echo "Image: {$next['image']}\n";
            }
        }
        break;

    case 'list':
    default:
        $tasks = loadTasks();
        $tasks = autoCompleteOverdueTasks($tasks);

        if (empty($tasks)) {
            echo "No tasks found.\n";
            exit(0);
        }

        echo "Your Tasks:\n";
        echo str_repeat('=', 60) . "\n";
        foreach ($tasks as $task) {
            $status = $task['done'] ? 'DONE' : 'PENDING';
            echo "[{$task['id']}] {$task['title']} ({$status})\n";
            echo "    Priority : {$task['priority']}\n";
            echo "    Deadline : " . ($task['deadline'] ?? '-') . "\n";
            if (!empty($task['description'])) {
                echo "    Desc     : {$task['description']}\n";
            }
            if (!empty($task['image'])) {
                echo "    Image    : {$task['image']}\n";
            }
            echo str_repeat('-', 60) . "\n";
        }
        break;
}

exit(0);