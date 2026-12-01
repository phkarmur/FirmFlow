<form class="task-pickup-form" method="post" action="{{ route('api.tasks.pickup', $task->id) }}" data-api-form data-reload>
    <button type="submit">Pick Up</button>
    <small role="status" data-form-status></small>
</form>
