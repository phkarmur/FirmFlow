<span class="task-due"<?= $task['is_overdue'] ? ' data-due="overdue"' : ($task['is_due_today'] ? ' data-due="today"' : '') ?>><?= e(firmDate($task['due_date'], $firm)) ?></span>
