let timerInterval = null;
let remainingSeconds = 25 * 60;
let currentMode = 'pomodoro';
let currentFilter = 'all';
let tasks = [];
let goal = { targetHours: 5, completedHours: 0 };

const timerModes = {
    pomodoro: { seconds: 25 * 60, label: 'Pomodoro Session' },
    short: { seconds: 5 * 60, label: 'Short Break' },
    long: { seconds: 15 * 60, label: 'Long Break' }
};

async function api(action, data = {}, url = 'index.php') {
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action, ...data })
    });

    const result = await response.json();
    if (!response.ok) {
        throw new Error(result.error || 'Something went wrong.');
    }
    return result;
}

function showError(message) {
    alert(message);
}

function renderTimer() {
    const minutes = Math.floor(remainingSeconds / 60);
    const seconds = remainingSeconds % 60;
    document.getElementById('timer').textContent =
        String(minutes).padStart(2, '0') + ':' + String(seconds).padStart(2, '0');
}

function setTimerMode(mode, button) {
    pauseTimer();
    currentMode = mode;
    remainingSeconds = timerModes[mode].seconds;
    document.getElementById('timerModeLabel').textContent = timerModes[mode].label;
    document.querySelectorAll('.mode-btn').forEach(btn => btn.classList.remove('active'));
    if (button) button.classList.add('active');
    renderTimer();
}

function startTimer() {
    if (timerInterval) return;
    timerInterval = setInterval(() => {
        if (remainingSeconds > 0) {
            remainingSeconds--;
            renderTimer();
        } else {
            pauseTimer();
            alert('Session completed! Great job.');
        }
    }, 1000);
}

function pauseTimer() {
    if (timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
    }
}

function resetTimer() {
    pauseTimer();
    remainingSeconds = timerModes[currentMode].seconds;
    renderTimer();
}

function renderTasks() {
    const list = document.getElementById('taskList');
    list.innerHTML = '';

    const filtered = tasks.filter(task => {
        if (currentFilter === 'active') return !task.completed;
        if (currentFilter === 'completed') return task.completed;
        return true;
    });

    if (filtered.length === 0) {
        const empty = document.createElement('li');
        empty.className = 'empty-state';
        empty.textContent = 'No tasks to show.';
        list.appendChild(empty);
    }

    filtered.forEach(task => {
        const li = document.createElement('li');
        li.className = 'task-item';

        const left = document.createElement('div');
        left.className = 'task-left';

        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.checked = task.completed;
        checkbox.addEventListener('change', () => updateTaskStatus(task.id, checkbox.checked));

        const span = document.createElement('span');
        span.className = 'task-text' + (task.completed ? ' completed' : '');
        span.textContent = task.title;

        left.append(checkbox, span);

        const actions = document.createElement('div');
        actions.className = 'task-actions';

        const editButton = document.createElement('button');
        editButton.type = 'button';
        editButton.className = 'secondary small';
        editButton.textContent = 'Edit';
        editButton.addEventListener('click', () => editTask(task));

        const deleteButton = document.createElement('button');
        deleteButton.type = 'button';
        deleteButton.className = 'danger small';
        deleteButton.textContent = 'Delete';
        deleteButton.addEventListener('click', () => deleteTask(task.id));

        actions.append(editButton, deleteButton);
        li.append(left, actions);
        list.appendChild(li);
    });

    const completed = tasks.filter(task => task.completed).length;
    document.getElementById('taskSummary').textContent =
        `${completed} of ${tasks.length} tasks completed`;
}

async function loadTasks() {
    const result = await api('tasks_list');
    tasks = result.tasks;
    renderTasks();
}

async function addTask(event) {
    event.preventDefault();
    const input = document.getElementById('newTaskInput');
    const title = input.value.trim();
    if (!title) return;

    try {
        await api('task_add', { title });
        input.value = '';
        await loadTasks();
    } catch (error) {
        showError(error.message);
    }
}

async function updateTaskStatus(id, completed) {
    try {
        const task = tasks.find(item => item.id === id);
        if (!task) return;
        await api('task_status', { id, completed });
        task.completed = completed;
        renderTasks();
    } catch (error) {
        showError(error.message);
        await loadTasks();
    }
}

async function editTask(task) {
    const title = prompt('Edit task:', task.title);
    if (title === null || title.trim() === '') return;
    try {
        const response = await fetch('edit.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: task.id, title: title.trim() })
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Could not edit task.');
        await loadTasks();
    } catch (error) {
        showError(error.message);
    }
}

async function deleteTask(id) {
    if (!confirm('Delete this task?')) return;
    try {
        await api('task_delete', { id });
        await loadTasks();
    } catch (error) {
        showError(error.message);
    }
}

async function clearCompletedTasks() {
    if (!confirm('Clear all completed tasks?')) return;
    try {
        await api('tasks_clear_completed');
        await loadTasks();
    } catch (error) {
        showError(error.message);
    }
}

function setTaskFilter(filter, button) {
    currentFilter = filter;
    document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
    if (button) button.classList.add('active');
    renderTasks();
}

function renderGoal() {
    const percent = goal.targetHours > 0
        ? Math.min(100, (goal.completedHours / goal.targetHours) * 100)
        : 0;

    document.getElementById('goalDescription').textContent =
        `Study for ${goal.targetHours} hours today`;
    document.getElementById('goalBar').style.width = percent + '%';
    document.getElementById('goalProgressText').textContent =
        `${goal.completedHours} / ${goal.targetHours} hours completed`;
    document.getElementById('goalTargetInput').value = goal.targetHours;
    document.getElementById('goalCompletedInput').value = goal.completedHours;
}

async function loadGoal() {
    const result = await api('goal_get');
    goal = result.goal;
    renderGoal();
}

function toggleGoalEditor(show) {
    const box = document.getElementById('goalEditBox');
    if (show === false) box.classList.remove('open');
    else box.classList.toggle('open');
}

async function adjustGoalHours(delta) {
    try {
        const result = await api('goal_delta', { delta });
        goal = result.goal;
        renderGoal();
    } catch (error) {
        showError(error.message);
    }
}

async function resetGoalProgress() {
    if (!confirm('Reset your completed study hours to zero?')) return;
    try {
        const result = await api('goal_reset');
        goal = result.goal;
        renderGoal();
    } catch (error) {
        showError(error.message);
    }
}

async function saveGoalSettings() {
    const targetHours = Number(document.getElementById('goalTargetInput').value);
    const completedHours = Number(document.getElementById('goalCompletedInput').value);

    try {
        const result = await api('goal_update', { targetHours, completedHours });
        goal = result.goal;
        renderGoal();
        toggleGoalEditor(false);
    } catch (error) {
        showError(error.message);
    }
}

document.addEventListener('DOMContentLoaded', async () => {
    renderTimer();
    try {
        await Promise.all([loadTasks(), loadGoal()]);
    } catch (error) {
        showError(error.message);
    }
});