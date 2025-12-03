<?php
require_once __DIR__ . '/config.php';

/**
 * Shared functions for Time Management Assistant
 */

// =========================================================
// Utility Functions
// =========================================================

function loadTasks(): array
{
    if (!file_exists(TASK_FILE)) {
        return [];
    }

    $json = file_get_contents(TASK_FILE);
    $data = json_decode($json, true);
    if (!is_array($data)) {
        return [];
    }

    return $data;
}

function saveTasks(array $tasks): void
{
    usort($tasks, function ($a, $b) {
        return ($a['id'] ?? 0) <=> ($b['id'] ?? 0);
    });

    file_put_contents(TASK_FILE, json_encode($tasks, JSON_PRETTY_PRINT));
}

function getNextId(array $tasks): int
{
    if (empty($tasks)) {
        return 1;
    }

    $maxId = max(array_column($tasks, 'id'));
    return $maxId + 1;
}

function clean(?string $value): string
{
    return trim(htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8'));
}

/**
 * Strict datetime parser: expects "YYYY-MM-DD HH:MM"
 * Returns normalized "Y-m-d H:i:s" or null on error.
 */
function parseDateTimeStrict(?string $value): ?string
{
    $value = trim((string)$value);
    if ($value === '') {
        return null;
    }

    // Expected: 2025-11-30 14:30
    $dt = DateTime::createFromFormat('Y-m-d H:i', $value);
    $errors = DateTime::getLastErrors();

    if ($dt === false || $errors['warning_count'] > 0 || $errors['error_count'] > 0) {
        return null;
    }

    // Normalize to consistent storage format
    return $dt->format('Y-m-d H:i:s');
}

function priorityWeight(string $priority): int
{
    $priority = strtolower($priority);
    return match ($priority) {
        'high'   => 3,
        'medium' => 2,
        'low'    => 1,
        default  => 1,
    };
}

/**
 * Sort tasks for display: high -> medium -> low, then by id.
 */
function sortTasksForDisplay(array $tasks): array
{
    usort($tasks, function ($a, $b) {
        $pA = priorityWeight($a['priority'] ?? 'medium');
        $pB = priorityWeight($b['priority'] ?? 'medium');
        if ($pA !== $pB) {
            return $pB <=> $pA; // higher first
        }
        return ($a['id'] ?? 0) <=> ($b['id'] ?? 0);
    });

    return $tasks;
}

/**
 * Auto-mark tasks as done if deadline is passed and task is still pending.
 */
function autoCompleteOverdueTasks(array $tasks): array
{
    $now = time();
    $changed = false;

    foreach ($tasks as &$task) {
        if (!($task['done'] ?? false) && !empty($task['deadline'])) {
            // Stored format is "Y-m-d H:i:s"
            $dt = DateTime::createFromFormat('Y-m-d H:i:s', $task['deadline']);
            if ($dt && $dt->getTimestamp() <= $now) {
                $task['done']    = true;
                $task['done_at'] = date('Y-m-d H:i:s');
                $changed = true;
            }
        }
    }
    unset($task);

    if ($changed) {
        saveTasks($tasks);
    }

    return $tasks;
}

function suggestNextTask(array $tasks): ?array
{
    $pending = array_filter($tasks, fn($t) => !$t['done']);
    if (empty($pending)) {
        return null;
    }

    usort($pending, function ($a, $b) {
        $pA = priorityWeight($a['priority']);
        $pB = priorityWeight($b['priority']);

        if ($pA !== $pB) {
            return $pB <=> $pA;
        }

        // Compare deadlines strictly using stored format
        if (!empty($a['deadline'])) {
            $dtA = DateTime::createFromFormat('Y-m-d H:i:s', $a['deadline']);
            $dA = $dtA ? $dtA->getTimestamp() : PHP_INT_MAX;
        } else {
            $dA = PHP_INT_MAX;
        }

        if (!empty($b['deadline'])) {
            $dtB = DateTime::createFromFormat('Y-m-d H:i:s', $b['deadline']);
            $dB = $dtB ? $dtB->getTimestamp() : PHP_INT_MAX;
        } else {
            $dB = PHP_INT_MAX;
        }

        return $dA <=> $dB;
    });

    return $pending[0] ?? null;
}

// =========================================================
// Core Actions
// =========================================================

function addTask(
    string $title,
    ?string $description,
    string $priority,
    ?string $deadline,
    ?string $imagePath = null
): string {
    $tasks = loadTasks();
    $id    = getNextId($tasks);
    $now   = date('Y-m-d H:i:s');

    $deadlineValue = null;
    if (!empty($deadline)) {
        $parsed = parseDateTimeStrict($deadline);
        if ($parsed === null) {
            return "Invalid deadline format. Use 'YYYY-MM-DD HH:MM'.";
        }
        $deadlineValue = $parsed;
    }

    $task = [
        'id'          => $id,
        'title'       => $title,
        'description' => $description ?: '',
        'priority'    => strtolower($priority) ?: 'medium',
        'deadline'    => $deadlineValue,
        'created_at'  => $now,
        'done'        => false,
        'done_at'     => null,
        // new field for image path (relative URL)
        'image'       => $imagePath,   // e.g. "uploads/abc123.jpg" or null
    ];

    $tasks[] = $task;
    saveTasks($tasks);

    return "Task added with ID: {$id}";
}

function markTaskDone(int $id): string
{
    $tasks = loadTasks();
    $found = false;

    foreach ($tasks as &$task) {
        if ($task['id'] === $id) {
            $task['done']    = true;
            $task['done_at'] = date('Y-m-d H:i:s');
            $found           = true;
            break;
        }
    }
    unset($task);

    if (!$found) {
        return "Task ID {$id} not found.";
    }

    saveTasks($tasks);
    return "Task ID {$id} marked as done.";
}

function deleteTask(int $id): string
{
    $tasks       = loadTasks();
    $beforeCount = count($tasks);

    $tasks = array_filter($tasks, fn($t) => $t['id'] !== $id);
    $afterCount = count($tasks);

    if ($beforeCount === $afterCount) {
        return "Task ID {$id} not found.";
    }

    saveTasks($tasks);
    return "Task ID {$id} deleted.";
}

function updateTaskPriority(int $id, string $priority): string
{
    $priority = strtolower($priority);
    $allowed = ['high', 'medium', 'low'];

    if (!in_array($priority, $allowed, true)) {
        return "Invalid priority value. Use high, medium, or low.";
    }

    $tasks = loadTasks();
    $found = false;

    foreach ($tasks as &$task) {
        if ($task['id'] === $id) {
            $task['priority'] = $priority;
            $found = true;
            break;
        }
    }
    unset($task);

    if (!$found) {
        return "Task ID {$id} not found.";
    }

    saveTasks($tasks);
    return "Task ID {$id} priority updated to {$priority}.";
}
