<?php
require_once __DIR__ . '/functions.php';


// -----------------------
// WEB MODE
// -----------------------


$action  = $_POST['action'] ?? $_GET['action'] ?? 'list';
$message = '';


// Filters (status + priority)
$statusFilter   = $_GET['status']   ?? 'all';   // all | pending | done
$priorityFilter = $_GET['priority'] ?? 'all';   // all | high | medium | low


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add') {
        $title       = clean($_POST['title'] ?? '');
        $description = clean($_POST['description'] ?? '');
        $priority    = clean($_POST['priority'] ?? 'medium');
        $deadline    = clean($_POST['deadline'] ?? '');


        // ---- Image upload handling ----
        $imagePath = null;

        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $tmpName  = $_FILES['image']['tmp_name'];
                $origName = $_FILES['image']['name'];
                $fileSize = $_FILES['image']['size'];

                // Basic validation
                $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

                if (!in_array($ext, $allowedExt, true)) {
                    $message = "Invalid image type. Allowed: " . implode(', ', $allowedExt);
                } elseif ($fileSize > 2 * 1024 * 1024) { // ~2MB
                    $message = "Image too large. Max 2MB.";
                } else {
                    // Ensure uploads directory exists
                    $uploadDir = __DIR__ . '/uploads';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }

                    // Generate unique file name
                    $newName  = uniqid('task_', true) . '.' . $ext;
                    $destPath = $uploadDir . '/' . $newName;

                    if (move_uploaded_file($tmpName, $destPath)) {
                        // Store relative path for use in HTML
                        $imagePath = 'uploads/' . $newName;
                    } else {
                        $message = "Failed to save uploaded image.";
                    }
                }
            } else {
                $message = "Error uploading image (code: " . (int)$_FILES['image']['error'] . ").";
            }
        }
        // ---- End upload handling ----

        if ($title === '') {
            $message = "Title is required.";
        } elseif (empty($message)) {
            // only call addTask if we don't already have an error message
            $message = addTask($title, $description, $priority, $deadline, $imagePath);
        }
    } elseif ($action === 'done') {
        $id      = (int)($_POST['id'] ?? 0);
        $message = markTaskDone($id);
    } elseif ($action === 'delete') {
        $id      = (int)($_POST['id'] ?? 0);
        $message = deleteTask($id);
    } elseif ($action === 'update_priority') {
        $id       = (int)($_POST['id'] ?? 0);
        $priority = clean($_POST['priority'] ?? 'medium');
        $message  = updateTaskPriority($id, $priority);
    }

    // After POST, redirect to avoid form resubmission
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit;
}


// For display
$tasks = loadTasks();
$tasks = autoCompleteOverdueTasks($tasks);
$tasks = sortTasksForDisplay($tasks);
$suggestedTask = suggestNextTask($tasks);


// Apply filters for UI
$filteredTasks = array_filter($tasks, function ($task) use ($statusFilter, $priorityFilter) {
    // status filter
    if ($statusFilter === 'pending' && $task['done']) {
        return false;
    }
    if ($statusFilter === 'done' && !$task['done']) {
        return false;
    }

    // priority filter
    if ($priorityFilter !== 'all' && strtolower($task['priority']) !== strtolower($priorityFilter)) {
        return false;
    }

    return true;
});
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Time Management Assistant (PHP)</title>
    <style>
        :root {
            --bg-main: #f4f5fb;
            --card-bg: #ffffff;
            --accent: #4f46e5;
            --accent-soft: #e0e7ff;
            --accent-strong: #4338ca;
            --text-main: #1f2933;
            --text-muted: #6b7280;
            --border-soft: #e5e7eb;
            --danger: #ef4444;
            --success: #16a34a;
            --warning: #f59e0b;
        }
        * { box-sizing: border-box; }
        body {
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            margin: 0;
            padding: 24px 12px;
            background: radial-gradient(circle at top, #e0f2fe 0, #f4f5fb 50%, #f9fafb 100%);
            color: var(--text-main);
        }
        .container {
            max-width: 1040px;
            margin: 0 auto;
            background: var(--card-bg);
            padding: 24px 32px 32px;
            border-radius: 16px;
            box-shadow:
                0 18px 45px rgba(15, 23, 42, 0.12),
                0 0 0 1px rgba(148, 163, 184, 0.2);
        }
        .header { text-align: center; margin-bottom: 20px; }
        .app-title {
            font-size: 26px;
            margin: 0;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--accent-strong);
        }
        .app-title span.icon {
            display: inline-flex;
            width: 28px;
            height: 28px;
            border-radius: 999px;
            align-items: center;
            justify-content: center;
            background: var(--accent-soft);
            color: var(--accent-strong);
            font-size: 16px;
        }
        .app-subtitle {
            margin: 4px 0 0;
            font-size: 13px;
            color: var(--text-muted);
        }
        .layout {
            display: grid;
            grid-template-columns: minmax(0, 1.2fr) minmax(0, 1.4fr);
            gap: 20px;
            margin-top: 8px;
        }
        .panel {
            background: #f9fafb;
            border-radius: 14px;
            padding: 16px 18px 18px;
            border: 1px solid var(--border-soft);
        }
        .panel-header {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        .panel-title {
            font-size: 16px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .panel-title-badge {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 2px 8px;
            border-radius: 999px;
            background: #e5e7eb;
            color: #4b5563;
        }
        .panel-subtitle {
            font-size: 12px;
            color: var(--text-muted);
        }
        .message {
            padding: 10px 12px;
            background: #ecfdf3;
            border-left: 4px solid var(--success);
            margin-bottom: 15px;
            border-radius: 6px;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .message::before {
            content: "✔";
            color: var(--success);
            font-size: 14px;
        }
        .suggest-box {
            border-radius: 10px;
            padding: 10px 12px;
            background: var(--accent-soft);
            border: 1px solid rgba(129, 140, 248, 0.7);
            margin-bottom: 12px;
            font-size: 13px;
        }
        .suggest-title {
            font-weight: 600;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .suggest-title::before {
            content: "⭐";
        }
        .suggest-main {
            font-size: 13px;
            margin-bottom: 4px;
        }
        .suggest-meta span {
            margin-right: 10px;
            color: var(--text-muted);
        }
        .form-horizontal { max-width: 100%; }
        .form-row {
            display: flex;
            align-items: center;
            margin-bottom: 10px;
            gap: 10px;
        }
        .form-row label {
            flex: 0 0 120px;
            font-size: 13px;
            font-weight: 600;
            color: var(--text-muted);
        }
        .form-row .form-control-wrapper { flex: 1; }
        .form-row input[type="text"],
        .form-row textarea,
        .form-row select,
        .form-row input[type="file"] {
            width: 100%;
            padding: 7px 9px;
            border-radius: 6px;
            border: 1px solid var(--border-soft);
            font-family: inherit;
            font-size: 13px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
            background: #ffffff;
        }
        .form-row input[type="text"]:focus,
        .form-row textarea:focus,
        .form-row select:focus,
        .form-row input[type="file"]:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 2px rgba(79, 70, 229, 0.15);
        }
        .form-row textarea {
            resize: vertical;
            max-height: 160px;
            min-height: 70px;
        }
        .form-hint {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 4px;
        }
        .form-actions {
            text-align: right;
            margin-top: 12px;
        }
        .btn-primary {
            cursor: pointer;
            padding: 7px 16px;
            border-radius: 999px;
            border: 1px solid var(--accent-strong);
            background: linear-gradient(135deg, var(--accent), var(--accent-strong));
            color: #fff;
            font-size: 13px;
            font-weight: 500;
            box-shadow: 0 6px 14px rgba(79, 70, 229, 0.35);
            transition: transform 0.12s ease, box-shadow 0.12s ease, background 0.12s ease;
        }
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 9px 18px rgba(79, 70, 229, 0.4);
        }
        .btn-primary:active {
            transform: translateY(0);
            box-shadow: 0 4px 10px rgba(79, 70, 229, 0.3);
        }
        .btn-secondary,
        .btn-danger {
            cursor: pointer;
            padding: 5px 10px;
            border-radius: 999px;
            font-size: 12px;
            border: none;
            color: #fff;
        }
        .btn-secondary { background: #6b7280; }
        .btn-secondary:hover { background: #4b5563; }
        .btn-danger { background: var(--danger); }
        .btn-danger:hover { background: #b91c1c; }
        .task-list-wrapper {
            overflow-x: auto;
            border-radius: 10px;
        }
        .task-list {
            border-collapse: collapse;
            width: 100%;
            margin-top: 4px;
            font-size: 13px;
            table-layout: fixed;
        }
        .task-list th,
        .task-list td {
            border: 1px solid var(--border-soft);
            padding: 7px 8px;
            vertical-align: top;
            background: #ffffff;
        }
        .task-list th {
            background: #f3f4ff;
            text-align: left;
            font-weight: 600;
            color: #374151;
        }
        .task-list tr:nth-child(even) td { background: #f9fafb; }
        .task-list tr:hover td { background: #eef2ff; }
        .task-title { font-weight: 500; }
        .task-desc {
            color: var(--text-muted);
            display: block;
            margin-top: 2px;
            max-width: 100%;
            word-wrap: break-word;
            overflow-wrap: break-word;
            white-space: pre-wrap;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-priority-high {
            background: #fee2e2;
            color: #b91c1c;
        }
        .badge-priority-medium {
            background: #fef3c7;
            color: #92400e;
        }
        .badge-priority-low {
            background: #dcfce7;
            color: #166534;
        }
        .badge-status-done {
            background: #dcfce7;
            color: #166534;
        }
        .badge-status-pending {
            background: #e0f2fe;
            color: #075985;
        }
        .done .task-title {
            text-decoration: line-through;
            color: #9ca3af;
        }
        form.inline {
            display: inline-block;
            margin: 2px 2px;
        }
        .no-tasks {
            font-size: 13px;
            color: var(--text-muted);
            padding: 4px 0 0;
        }
        .legend {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 11px;
            margin-bottom: 8px;
            align-items: center;
        }
        .legend span.label {
            font-weight: 600;
            color: var(--text-muted);
            margin-right: 4px;
        }
        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            font-size: 11px;
            margin-bottom: 8px;
            align-items: center;
        }
        .filter-chip {
            padding: 3px 8px;
            border-radius: 999px;
            border: 1px solid #d1d5db;
            background: #f9fafb;
            color: #4b5563;
            text-decoration: none;
        }
        .filter-chip.active {
            background: #e0e7ff;
            border-color: #4f46e5;
            color: #312e81;
            font-weight: 600;
        }
        @media (max-width: 800px) {
            .layout { grid-template-columns: 1fr; }
        }
        @media (max-width: 600px) {
            .form-row {
                flex-direction: column;
                align-items: flex-start;
            }
            .form-row label { flex: none; }
            .form-actions { text-align: left; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h1 class="app-title">
            <span class="icon">⏱</span>
            <span>Time Management Assistant</span>
        </h1>
        <p class="app-subtitle">
            Plan your tasks, focus on what matters, and let the assistant guide your next move.
        </p>
    </div>

    <?php if (!empty($message)): ?>
        <div class="message">
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <div class="layout">
        <!-- Left: Suggested + Add Task -->
        <div class="panel">
            <div class="panel-header">
                <div>
                    <div class="panel-title">
                        Next Step
                        <span class="panel-title-badge">Assistant</span>
                    </div>
                    <div class="panel-subtitle">
                        See what you should do next, then add or adjust your tasks.
                    </div>
                </div>
            </div>

            <?php if ($suggestedTask): ?>
                <div class="suggest-box">
                    <div class="suggest-title">Suggested next task</div>
                    <div class="suggest-main">
                        <span class="<?= $suggestedTask['done'] ? 'done' : ''; ?>">
                            [<?= $suggestedTask['id']; ?>]
                            <?= htmlspecialchars($suggestedTask['title'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                    <div class="suggest-meta">
                        <span>
                            Priority:
                            <span class="badge
                                <?php if ($suggestedTask['priority'] === 'high'): ?>
                                    badge-priority-high
                                <?php elseif ($suggestedTask['priority'] === 'medium'): ?>
                                    badge-priority-medium
                                <?php else: ?>
                                    badge-priority-low
                                <?php endif; ?>
                            ">
                                <?= htmlspecialchars(ucfirst($suggestedTask['priority']), ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </span>
                        <span>Deadline: <?= $suggestedTask['deadline'] ?: '-'; ?></span>
                    </div>
                    <?php if (!empty($suggestedTask['description'])): ?>
                        <div class="suggest-meta" style="margin-top: 4px;">
                            <span>Description:</span>
                            <span><?= nl2br(htmlspecialchars($suggestedTask['description'], ENT_QUOTES, 'UTF-8')); ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($suggestedTask['image'])): ?>
                        <div class="suggest-meta" style="margin-top: 6px;">
                            <span>Image:</span>
                            <div>
                                <img src="<?= htmlspecialchars($suggestedTask['image'], ENT_QUOTES, 'UTF-8'); ?>"
                                     alt="Task image"
                                     style="max-width: 100%; max-height: 200px; border-radius: 6px; margin-top: 4px;">
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="panel-header" style="margin-top: 10px;">
                <div>
                    <div class="panel-title">Add New Task</div>
                    <div class="panel-subtitle">
                        Create a clear and focused task with priority and optional deadline.
                    </div>
                </div>
            </div>

            <form method="post" class="form-horizontal" enctype="multipart/form-data">
                <input type="hidden" name="action" value="add">

                <div class="form-row">
                    <label for="title">Title*</label>
                    <div class="form-control-wrapper">
                        <input type="text" id="title" name="title" required
                               placeholder="e.g. Study PHP OOP, Prepare presentation">
                    </div>
                </div>

                <div class="form-row">
                    <label for="description">Description</label>
                    <div class="form-control-wrapper">
                        <textarea id="description" name="description" rows="3"
                                  placeholder="Add a short note or steps for this task..."></textarea>
                    </div>
                </div>

                <div class="form-row">
                    <label for="priority">Priority</label>
                    <div class="form-control-wrapper">
                        <select id="priority" name="priority">
                            <option value="high">High (do it first)</option>
                            <option value="medium" selected>Medium</option>
                            <option value="low">Low (can wait)</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <label for="deadline">Deadline</label>
                    <div class="form-control-wrapper">
                        <input type="text" id="deadline" name="deadline" placeholder="YYYY-MM-DD HH:MM">
                        <div class="form-hint">
                            Format: 2025-11-30 14:30 (YYYY-MM-DD HH:MM). Hours = 00–23, minutes = 00–59.
                            If passed, the task will be automatically marked as done.
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <label for="image">Image</label>
                    <div class="form-control-wrapper">
                        <input type="file" id="image" name="image" accept="image/*">
                        <div class="form-hint">
                            Optional. Upload a related image (PNG, JPG, JPEG, GIF, WEBP). Max ~2MB.
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary">Add Task</button>
                </div>
            </form>
        </div>

        <!-- Right: Task List -->
        <div class="panel">
            <div class="panel-header">
                <div>
                    <div class="panel-title">
                        Your Tasks
                        <span class="panel-title-badge">Overview</span>
                    </div>
                    <div class="panel-subtitle">
                        Tasks are ordered by priority: High at the top, then Medium, then Low.
                    </div>
                </div>
            </div>

            <!-- Legend -->
            <div class="legend">
                <span class="label">Legend:</span>
                <span class="badge badge-priority-high">High</span>
                <span class="badge badge-priority-medium">Medium</span>
                <span class="badge badge-priority-low">Low</span>
                <span class="badge badge-status-pending">Pending</span>
                <span class="badge badge-status-done">Done</span>
            </div>

            <!-- Filters -->
            <div class="filters">
                <span class="label">Filter:</span>
                <?php
                $baseUrl = strtok($_SERVER['REQUEST_URI'], '?');
                $mkUrl = function ($status, $priority) use ($baseUrl) {
                    $params = [];
                    if ($status !== 'all')   $params['status'] = $status;
                    if ($priority !== 'all') $params['priority'] = $priority;
                    $q = http_build_query($params);
                    return $baseUrl . ($q ? '?' . $q : '');
                };
                ?>
                <!-- Status filters -->
                <span>Status:</span>
                <a class="filter-chip <?= $statusFilter === 'all' ? 'active' : '' ?>"
                   href="<?= htmlspecialchars($mkUrl('all', $priorityFilter), ENT_QUOTES, 'UTF-8'); ?>">All</a>
                <a class="filter-chip <?= $statusFilter === 'pending' ? 'active' : '' ?>"
                   href="<?= htmlspecialchars($mkUrl('pending', $priorityFilter), ENT_QUOTES, 'UTF-8'); ?>">Pending</a>
                <a class="filter-chip <?= $statusFilter === 'done' ? 'active' : '' ?>"
                   href="<?= htmlspecialchars($mkUrl('done', $priorityFilter), ENT_QUOTES, 'UTF-8'); ?>">Done</a>

                <!-- Priority filters -->
                <span style="margin-left:6px;">Priority:</span>
                <a class="filter-chip <?= $priorityFilter === 'all' ? 'active' : '' ?>"
                   href="<?= htmlspecialchars($mkUrl($statusFilter, 'all'), ENT_QUOTES, 'UTF-8'); ?>">All</a>
                <a class="filter-chip <?= $priorityFilter === 'high' ? 'active' : '' ?>"
                   href="<?= htmlspecialchars($mkUrl($statusFilter, 'high'), ENT_QUOTES, 'UTF-8'); ?>">High</a>
                <a class="filter-chip <?= $priorityFilter === 'medium' ? 'active' : '' ?>"
                   href="<?= htmlspecialchars($mkUrl($statusFilter, 'medium'), ENT_QUOTES, 'UTF-8'); ?>">Medium</a>
                <a class="filter-chip <?= $priorityFilter === 'low' ? 'active' : '' ?>"
                   href="<?= htmlspecialchars($mkUrl($statusFilter, 'low'), ENT_QUOTES, 'UTF-8'); ?>">Low</a>
            </div>

            <?php if (empty($filteredTasks)): ?>
                <div class="no-tasks">
                    No tasks match the current filter. Try changing status or priority filters.
                </div>
            <?php else: ?>
                <div class="task-list-wrapper">
                    <table class="task-list">
                        <thead>
                        <tr>
                            <th style="width:40px;">ID</th>
                            <th style="width:26%;">Task</th>
                            <th style="width:18%;">Priority</th>
                            <th style="width:18%;">Deadline</th>
                            <th style="width:14%;">Status</th>
                            <th style="width:18%;">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($filteredTasks as $task): ?>
                            <tr class="<?= $task['done'] ? 'done' : ''; ?>">
                                <td><?= (int)$task['id']; ?></td>
                                <td>
                                    <div class="task-title">
                                        <?= htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                    <?php if (!empty($task['description'])): ?>
                                        <span class="task-desc">
                                            <?= nl2br(htmlspecialchars($task['description'], ENT_QUOTES, 'UTF-8')); ?>
                                        </span>
                                    <?php endif; ?>

                                    <?php if (!empty($task['image'])): ?>
                                        <div style="margin-top: 6px;">
                                            <img src="<?= htmlspecialchars($task['image'], ENT_QUOTES, 'UTF-8'); ?>"
                                                 alt="Task image"
                                                 style="max-width: 100%; max-height: 160px; border-radius: 6px;">
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $p = strtolower($task['priority'] ?? 'medium');
                                    $pClass = 'badge-priority-medium';
                                    if ($p === 'high') {
                                        $pClass = 'badge-priority-high';
                                    } elseif ($p === 'low') {
                                        $pClass = 'badge-priority-low';
                                    }
                                    ?>
                                    <span class="badge <?= $pClass; ?>">
                                        <?= htmlspecialchars(ucfirst($p), ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td>
                                    <?= $task['deadline'] ? htmlspecialchars($task['deadline'], ENT_QUOTES, 'UTF-8') : '-'; ?>
                                </td>
                                <td>
                                    <?php if ($task['done']): ?>
                                        <span class="badge badge-status-done">Done</span>
                                    <?php else: ?>
                                        <span class="badge badge-status-pending">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <!-- Change priority dropdown -->
                                    <form method="post" class="inline">
                                        <input type="hidden" name="action" value="update_priority">
                                        <input type="hidden" name="id" value="<?= (int)$task['id']; ?>">
                                        <select name="priority" onchange="this.form.submit()" style="font-size:11px; padding:2px 4px;">
                                            <option value="high"   <?= strtolower($task['priority']) === 'high'   ? 'selected' : ''; ?>>High</option>
                                            <option value="medium" <?= strtolower($task['priority']) === 'medium' ? 'selected' : ''; ?>>Medium</option>
                                            <option value="low"    <?= strtolower($task['priority']) === 'low'    ? 'selected' : ''; ?>>Low</option>
                                        </select>
                                    </form>

                                    <?php if (!$task['done']): ?>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="action" value="done">
                                            <input type="hidden" name="id" value="<?= (int)$task['id']; ?>">
                                            <button type="submit" class="btn-secondary">Mark Done</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" class="inline"
                                          onsubmit="return confirm('Delete this task?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$task['id']; ?>">
                                        <button type="submit" class="btn-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>