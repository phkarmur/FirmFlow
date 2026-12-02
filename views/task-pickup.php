<form class="task-pickup-form" method="post" action="<?= e($taskApi($task['id'].'/pickup')) ?>" data-api-form data-reload>
    <button type="submit">Pick Up</button><small role="status" data-form-status></small>
</form>
