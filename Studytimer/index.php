<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = requireApiUserId();
    $body = readJsonBody();
    $action = (string)($body['action'] ?? '');
    $pdo = getDb();

    try {
        if ($action === 'tasks_list') {
            $stmt = $pdo->prepare('SELECT id, title, completed FROM tasks WHERE user_id = ? ORDER BY id DESC');
            $stmt->execute([$userId]);
            $tasks = array_map(static function ($row) {
                return ['id' => (int)$row['id'], 'title' => (string)$row['title'], 'completed' => (bool)$row['completed']];
            }, $stmt->fetchAll());
            jsonResponse(['tasks' => $tasks]);
        }

        if ($action === 'task_add') {
            $title = trim((string)($body['title'] ?? ''));
            if ($title === '' || mb_strlen($title) > 120) {
                jsonResponse(['error' => 'Task title must be between 1 and 120 characters.'], 400);
            }
            $stmt = $pdo->prepare('INSERT INTO tasks (user_id, title, completed) VALUES (?, ?, 0)');
            $stmt->execute([$userId, $title]);
            jsonResponse(['task' => ['id' => (int)$pdo->lastInsertId(), 'title' => $title, 'completed' => false]], 201);
        }

        if ($action === 'task_status') {
            $id = (int)($body['id'] ?? 0);
            $completed = !empty($body['completed']) ? 1 : 0;
            $stmt = $pdo->prepare('UPDATE tasks SET completed = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$completed, $id, $userId]);
            jsonResponse(['updated' => true]);
        }

        if ($action === 'task_delete') {
            $id = (int)($body['id'] ?? 0);
            $stmt = $pdo->prepare('DELETE FROM tasks WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            jsonResponse(['deleted' => true]);
        }

        if ($action === 'tasks_clear_completed') {
            $stmt = $pdo->prepare('DELETE FROM tasks WHERE user_id = ? AND completed = 1');
            $stmt->execute([$userId]);
            jsonResponse(['cleared' => true]);
        }

        if ($action === 'goal_get') {
            $stmt = $pdo->prepare('SELECT target_hours, completed_hours FROM goals WHERE user_id = ?');
            $stmt->execute([$userId]);
            $goal = $stmt->fetch();
            if (!$goal) {
                $pdo->prepare('INSERT INTO goals (user_id, target_hours, completed_hours) VALUES (?, 5.00, 0.00)')->execute([$userId]);
                $goal = ['target_hours' => 5, 'completed_hours' => 0];
            }
            jsonResponse(['goal' => ['targetHours' => (float)$goal['target_hours'], 'completedHours' => (float)$goal['completed_hours']]]);
        }

        if ($action === 'goal_update') {
            $target = (float)($body['targetHours'] ?? 5);
            $completed = (float)($body['completedHours'] ?? 0);
            if ($target < 0.5 || $target > 24 || $completed < 0 || $completed > 24) {
                jsonResponse(['error' => 'Target must be 0.5-24 and completed 0-24 hours.'], 400);
            }
            $stmt = $pdo->prepare('INSERT INTO goals (user_id, target_hours, completed_hours) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE target_hours = VALUES(target_hours), completed_hours = VALUES(completed_hours)');
            $stmt->execute([$userId, $target, $completed]);
            jsonResponse(['goal' => ['targetHours' => $target, 'completedHours' => $completed]]);
        }

        if ($action === 'goal_delta' || $action === 'goal_reset') {
            $stmt = $pdo->prepare('SELECT target_hours, completed_hours FROM goals WHERE user_id = ?');
            $stmt->execute([$userId]);
            $goal = $stmt->fetch() ?: ['target_hours' => 5, 'completed_hours' => 0];
            $target = (float)$goal['target_hours'];
            $completed = $action === 'goal_reset' ? 0 : max(0, round((float)$goal['completed_hours'] + (float)($body['delta'] ?? 0), 2));
            $pdo->prepare('INSERT INTO goals (user_id, target_hours, completed_hours) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE target_hours = VALUES(target_hours), completed_hours = VALUES(completed_hours)')->execute([$userId, $target, $completed]);
            jsonResponse(['goal' => ['targetHours' => $target, 'completedHours' => $completed]]);
        }

        jsonResponse(['error' => 'Unknown action.'], 400);
    } catch (Throwable $e) {
        jsonResponse(['error' => 'A database error occurred.'], 500);
    }
}

requireLoginPage();
$displayName = (string)($_SESSION['display_name'] ?? $_SESSION['username'] ?? 'Student');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>StudyTimer</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<header>
    <h2>StudyTimer</h2>
    <div class="header-right">
        <nav id="mainNav">
            <a href="#homeSection">Home</a>
            <a href="#timerSection">Timer</a>
            <a href="#tasksSection">Tasks</a>
            <a href="#goalSection">Goal</a>
        </nav>
        <div class="user-bar">
            <span class="user-badge"><?= htmlspecialchars($displayName) ?></span>
            <a class="logout-link" href="logout.php">Logout</a>
        </div>
    </div>
</header>

<div id="appView" class="container" data-user="<?= htmlspecialchars($displayName) ?>">
    <div class="welcome" id="homeSection">
        <h1>Welcome back, <span id="welcomeUsername"><?= htmlspecialchars($displayName) ?></span>!</h1>
        <p>Stay focused, study smarter, reach your goals.</p>
    </div>

    <div class="cards">
        <div class="card timer-card" id="timerSection">
            <h2>Focus Timer</h2>
            <p id="timerModeLabel">Pomodoro Session</p>
            <div class="mode-pills">
                <button class="mode-btn active" onclick="setTimerMode('pomodoro', this)">Pomodoro (25m)</button>
                <button class="mode-btn" onclick="setTimerMode('short', this)">Short Break (5m)</button>
                <button class="mode-btn" onclick="setTimerMode('long', this)">Long Break (15m)</button>
            </div>
            <div id="timer">25:00</div>
            <div class="timer-actions">
                <button onclick="startTimer()">START</button>
                <button class="secondary" onclick="pauseTimer()">PAUSE</button>
                <button class="secondary" onclick="resetTimer()">RESET</button>
            </div>
        </div>

        <div class="card" id="tasksSection">
            <h2>Today's Tasks</h2>
            <form class="task-form" onsubmit="addTask(event)">
                <input type="text" id="newTaskInput" placeholder="Add a new study task..." maxlength="120" required>
                <button type="submit">Add</button>
            </form>
            <div class="task-filters">
                <div class="filter-group">
                    <button type="button" class="filter-btn active" onclick="setTaskFilter('all', this)">All</button>
                    <button type="button" class="filter-btn" onclick="setTaskFilter('active', this)">Pending</button>
                    <button type="button" class="filter-btn" onclick="setTaskFilter('completed', this)">Done</button>
                </div>
                <button type="button" class="secondary small" onclick="clearCompletedTasks()">Clear Done</button>
            </div>
            <ul id="taskList" class="task-list"></ul>
            <p id="taskSummary" class="task-summary"></p>
        </div>
    </div>

    <div class="card" id="goalSection">
        <div class="goal-header">
            <div>
                <h2>Today's Study Goal</h2>
                <p id="goalDescription">Study for 5 hours today</p>
            </div>
            <button type="button" class="secondary small" onclick="toggleGoalEditor()">Edit Goal</button>
        </div>
        <div class="progress"><div class="bar" id="goalBar"></div></div>
        <p id="goalProgressText">0 / 5 hours completed</p>
        <div class="goal-controls">
            <button type="button" class="small" onclick="adjustGoalHours(0.5)">+0.5 hr</button>
            <button type="button" class="secondary small" onclick="adjustGoalHours(-0.5)">-0.5 hr</button>
            <button type="button" class="secondary small" onclick="resetGoalProgress()">Reset Progress</button>
        </div>
        <div id="goalEditBox" class="goal-edit-box">
            <div class="field">
                <label for="goalTargetInput">Target Hours</label>
                <input type="number" id="goalTargetInput" min="0.5" max="24" step="0.5">
            </div>
            <div class="field">
                <label for="goalCompletedInput">Completed Hours</label>
                <input type="number" id="goalCompletedInput" min="0" max="24" step="0.25">
            </div>
            <button type="button" class="small" onclick="saveGoalSettings()">Save</button>
            <button type="button" class="secondary small" onclick="toggleGoalEditor(false)">Cancel</button>
        </div>
    </div>

    <div class="quote">
        <h2>"Small progress is still progress."</h2>
        <p>Keep going! ♡</p>
    </div>
</div>
<script src="script.js"></script>
</body>
</html>