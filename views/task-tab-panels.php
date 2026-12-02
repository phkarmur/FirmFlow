<?php
$roleLabels = ['assigned' => 'Assigned to', 'leader' => 'Leader', 'manager' => 'Manager'];
$history = [];
foreach ($task['assignment_logs'] as $entry) {
    $history[] = [
        'at' => $entry['changed_at'], 'who' => $entry['changed_by_name'], 'reason' => $entry['reason'], 'kind' => $entry['trigger'],
        'text' => match ($entry['field']) {
            'member_added' => 'added member '.$entry['new_user_name'],
            'member_removed' => 'removed member '.$entry['old_user_name'],
            default => ($roleLabels[$entry['field']] ?? ucfirst(str_replace('_', ' ', $entry['field']))).': '.$entry['old_user_name'].' → '.$entry['new_user_name'],
        },
    ];
}
foreach ($task['status_logs'] as $entry) {
    $history[] = [
        'at' => $entry['changed_at'], 'who' => $entry['changed_by_name'], 'reason' => $entry['reason'], 'kind' => 'status',
        'text' => 'status: '.$caption($entry['old_status']).' → '.$caption($entry['new_status']),
    ];
}
usort($history, static fn (array $a, array $b): int => strcmp((string) $b['at'], (string) $a['at']));
$totalMinutes = array_sum(array_column($task['time_logs'], 'minutes'));
$duration = static fn (int $minutes): string => intdiv($minutes, 60).'h '.($minutes % 60).'m';
$fileSize = static fn (int $bytes): string => $bytes < 1024 ? $bytes.' B' : ($bytes < 1048576 ? round($bytes / 1024).' KB' : number_format($bytes / 1048576, 1).' MB');
$mentionNames = array_values(array_filter(array_column($staff, 'full_name')));
usort($mentionNames, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
$mentionPattern = '/(@(?:'.implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $mentionNames)).($mentionNames ? '|' : '').'[\p{L}\p{N}._-]+))/u';
$commentText = static function (string $body) use ($mentionPattern): string {
    $parts = preg_split($mentionPattern, $body, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$body];
    $html = '';
    foreach ($parts as $index => $part) {
        $html .= $index % 2 === 1 ? '<span class="task-mention">'.e($part).'</span>' : e($part);
    }

    return $html;
};
$tabs = [
    'milestones' => ['Milestones', count($task['milestones'])], 'todos' => ['Checklist', count($task['todos'])],
    'issues' => ['Issues', count($issues)], 'comments' => ['Comments', count($task['comments'])],
    'files' => ['Files', count($task['attachments'])], 'timelogs' => ['Time', count($task['time_logs'])],
    'history' => ['History', count($history)],
];
?>
<div class="task-tab-container" data-task-tabs>
    <nav class="task-tab-list" aria-label="Task information">
        <?php foreach ($tabs as $panel => [$name, $number]): ?>
            <?php if ($panel !== 'files' || $permissions['can_work']): ?>
                <button type="button" data-task-tab="<?= e($panel) ?>"><?= e($name) ?> <span class="task-tab-count<?= $panel === 'issues' && $number ? ' is-alert' : '' ?>"><?= e($number) ?></span></button>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <div class="task-panel-viewport" data-task-panel-viewport>
        <section id="task-panel-milestones" data-task-panel="milestones" class="workspace-panel task-panel">
            <h2 class="visually-hidden">Milestones</h2>
            <?php if (!$task['milestones']): ?><p class="task-panel-empty">This task type has no milestones.</p><?php endif; ?>
            <ol class="task-steps">
                <?php foreach ($task['milestones'] as $index => $item): ?>
                    <?php $done = $item['status'] === 'done'; ?>
                    <li class="task-step<?= $done ? ' is-done' : '' ?>">
                        <span class="task-step-number" aria-hidden="true"><?php if ($done) icon('Check'); else echo e($index + 1); ?></span>
                        <div class="task-step-body">
                            <p class="task-step-name"><?= e($item['milestone_name']) ?>
                                <?php if ($item['is_terminal']): ?><span class="chip chip-emerald">Completes the task</span><?php endif; ?>
                                <span class="visually-hidden"><?= $done ? '(done)' : '(pending)' ?></span></p>
                            <p class="task-step-meta"><?= $done ? e(($item['done_by_name'] ?: 'Someone').' · '.firmDate($item['done_at'], $firm, true)) : 'Pending' ?></p>
                        </div>
                        <?php if (!$done && $open && ($permissions['is_admin'] || array_intersect($permissions['roles'], $item['can_be_completed_by'] ?: ['assigned','leader','manager']))): ?>
                            <?php actionStart($action('tick_milestone'), hidden: $version + ['milestone_id' => $item['milestone']], attributes: ['class' => 'task-action task-inline-form']); ?>
                            <button type="submit" class="btn-sm btn-primary" aria-label="Mark <?= e($item['milestone_name']) ?> done"><?php icon('Check'); ?> Done</button>
                            <?php actionEnd(); ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
        <section id="task-panel-todos" data-task-panel="todos" class="workspace-panel task-panel">
            <h2 class="visually-hidden">Checklist</h2>
            <?php if (!$task['todos']): ?><p class="task-panel-empty">No checklist items.</p><?php endif; ?>
            <ul class="task-checklist">
                <?php foreach ($task['todos'] as $todo): ?>
                    <?php $editable = $permissions['can_work'] && $open; ?>
                    <li>
                        <?php if ($editable) actionStart($action('toggle_todo'), hidden: ['todo_id' => $todo['id']], attributes: ['class' => 'task-action task-check-form']); ?>
                        <label class="task-check<?= $todo['is_done'] ? ' is-done' : '' ?><?= $editable ? ' is-editable' : '' ?>">
                            <input type="checkbox"<?= $todo['is_done'] ? ' checked' : '' ?><?= $editable ? ' data-autosubmit' : ' disabled' ?>>
                            <span class="task-check-body">
                                <span class="task-check-text"><?= e($todo['text']) ?></span>
                                <?php if ($todo['is_mandatory']): ?><span class="task-mandatory">Mandatory</span><?php endif; ?>
                                <?php if ($todo['is_done'] && $todo['done_by_name']): ?><small class="task-check-meta"><?= e($todo['done_by_name'].' · '.firmDate($todo['done_at'], $firm, true)) ?></small><?php endif; ?>
                            </span>
                        </label>
                        <?php if ($editable): ?><noscript><button type="submit" class="btn-sm"><?= $todo['is_done'] ? 'Mark open' : 'Mark done' ?></button></noscript><?php actionEnd(); endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <section id="task-panel-issues" data-task-panel="issues" class="workspace-panel task-panel">
            <h2 class="visually-hidden">Issues</h2>
            <?php if ($permissions['can_work'] && $live): ?>
                <?php actionStart($action('raise_issue'), attributes: ['class' => 'task-action task-raise-form']); ?>
                <select name="label_id" aria-label="Issue type" required>
                    <option value="">Issue type…</option>
                    <?php foreach ($labels as $label): ?><option value="<?= e($label['id']) ?>"><?= e($label['name']) ?><?= !empty($label['is_client_side']) ? ' (client)' : '' ?></option><?php endforeach; ?>
                </select>
                <input name="detail" aria-label="Issue detail" placeholder="Detail (optional)">
                <input name="due_date" id="new-issue-due-date" type="date" aria-label="Follow-up date" title="Follow-up date (optional)" data-nullable>
                <button type="submit" class="btn-danger">Raise</button>
                <?php actionEnd(); ?>
            <?php endif; ?>
            <?php if (!$task['issues']): ?><p class="task-panel-empty">No issues.</p><?php endif; ?>
            <?php foreach ($task['issues'] as $issue): ?>
                <article class="task-issue<?= $issue['status'] === 'open' ? ' is-open' : '' ?>">
                    <div class="task-issue-body">
                        <p class="task-issue-title"><?= e($issue['label_name']) ?>
                            <?php if ($issue['is_client_side']): ?><span class="chip chip-amber">Waiting on client</span><?php endif; ?>
                            <?php if ($issue['blocks_completion'] && $issue['status'] === 'open'): ?><span class="chip chip-rose">Blocks completion</span><?php endif; ?>
                            <?php if ($issue['status'] !== 'open'): ?><span class="chip chip-emerald"><?= e(ucfirst($issue['status'])) ?></span><?php endif; ?>
                        </p>
                        <?php if ($issue['detail']): ?><p class="task-issue-detail"><?= e($issue['detail']) ?></p><?php endif; ?>
                        <p class="task-item-meta">Raised by <?= e($issue['raised_by_name'] ?: '—') ?> · <?= e(firmDate($issue['raised_at'], $firm, true)) ?><?php if ($issue['due_date']): ?> · follow up <?= e(firmDate($issue['due_date'], $firm)) ?><?php endif; ?></p>
                        <?php if ($issue['status'] !== 'open'): ?>
                            <p class="task-item-meta task-issue-resolved">Resolved by <?= e($issue['resolved_by_name'] ?: '—') ?> · <?= e(firmDate($issue['resolved_at'], $firm, true)) ?><?php if ($issue['resolution_note']): ?> — <?= e($issue['resolution_note']) ?><?php endif; ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($issue['status'] === 'open' && $permissions['can_work']): ?>
                        <button type="button" class="btn-sm task-resolve-button" data-task-modal="task-resolve-dialog" aria-haspopup="dialog"
                            data-modal-values="<?= e(json_encode(['issue_id' => $issue['id']])) ?>" data-modal-text-issue_label="<?= e($issue['label_name'].($issue['detail'] ? ' — '.$issue['detail'] : '')) ?>">Resolve</button>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
        <?php if ($permissions['can_work']): ?>
            <section id="task-panel-files" data-task-panel="files" class="workspace-panel task-panel">
                <h2 class="visually-hidden">Files</h2>
                <?php
                // Physical documents in the document register linked to this task (rendered inside TaskPages::render).
                try {
                    $registerDocuments = (new \FirmFlow\DocumentRegister($this->db, $firm))->taskCount($task['id']);
                } catch (\PDOException) {
                    $registerDocuments = null;
                }
                ?>
                <?php if ($registerDocuments !== null): ?>
                    <p class="task-register-link"><?php icon('FolderOpen'); ?>
                        <span><?= $registerDocuments ? e($registerDocuments).' physical '.($registerDocuments === 1 ? 'document' : 'documents').' in the register' : 'No physical documents recorded in the register' ?></span>
                        <a href="<?= e($http->url('/registers/documents?task='.$task['id'])) ?>"><?= $registerDocuments ? 'View in register' : 'Open register' ?> →</a>
                    </p>
                <?php endif; ?>
                <?php if ($live): ?>
                    <?php actionStart($action('upload_attachment'), attributes: ['enctype' => 'multipart/form-data', 'data-task-file-form' => true]); ?>
                    <label class="task-file-drop" data-task-file-drop>
                        <?php icon('Upload'); ?>
                        <strong>Drop a file here or click to choose</strong>
                        <small>PDF, JPG, PNG, XLSX, XLS, CSV, DOCX, DOC, ZIP, JSON, TXT</small>
                        <input type="file" name="file" class="visually-hidden" accept=".pdf,.jpg,.jpeg,.png,.xlsx,.xls,.csv,.docx,.doc,.zip,.json,.txt" required>
                    </label>
                    <noscript><button type="submit">Upload</button></noscript>
                    <?php actionEnd(); ?>
                <?php endif; ?>
                <?php if (!$task['attachments']): ?><p class="task-panel-empty">No files.</p><?php else: ?>
                    <ul class="task-file-list">
                        <?php foreach ($task['attachments'] as $attachment): ?>
                            <li>
                                <?php icon('Paperclip', 'task-file-icon'); ?>
                                <div class="task-file-body">
                                    <a href="<?= e($http->url($attachment['download_url'])) ?>" class="task-file-name"><?= e($attachment['file_name']) ?></a>
                                    <small class="task-item-meta"><?= e($fileSize((int) $attachment['size_bytes'])) ?> · <?= e($attachment['uploaded_by_name'] ?: '—') ?> · <?= e(firmDate($attachment['created_at'], $firm, true)) ?></small>
                                </div>
                                <a class="btn btn-icon" href="<?= e($http->url($attachment['download_url'])) ?>" aria-label="Download <?= e($attachment['file_name']) ?>" title="Download"><?php icon('Download'); ?></a>
                                <?php if ($permissions['is_admin'] || $attachment['uploaded_by'] === $actor['id']): ?>
                                    <?php actionStart($action('delete_attachment'), hidden: ['attachment_id' => $attachment['id']],
                                        attributes: ['data-confirm' => 'Remove this attachment?', 'class' => 'task-action task-inline-form']); ?>
                                    <button type="submit" class="btn-icon is-danger" aria-label="Remove <?= e($attachment['file_name']) ?>" title="Remove"><?php icon('Trash2'); ?></button>
                                    <?php actionEnd(); ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <section id="task-panel-comments" data-task-panel="comments" class="workspace-panel task-panel">
            <h2 class="visually-hidden">Comments</h2>
            <?php if (!$task['comments']): ?><p class="task-panel-empty">No comments yet.</p><?php endif; ?>
            <?php foreach ($task['comments'] as $comment): ?>
                <article class="task-comment">
                    <p class="task-item-meta"><strong><?= e($comment['user_name'] ?: 'System') ?></strong> · <?= e(firmDate($comment['created_at'], $firm, true)) ?></p>
                    <div class="preserve-lines task-comment-body"><?= $commentText($comment['body']) ?></div>
                </article>
            <?php endforeach; ?>
            <?php if ($permissions['can_work'] && $live): ?>
                <?php actionStart($action('add_comment'), attributes: ['class' => 'settings-form task-action task-comment-form']); ?>
                <div class="mention-field" data-mention-field>
                    <?php textField('Comment', 'body', attributes: ['maxlength' => 10000, 'rows' => 2, 'placeholder' => 'Write a comment. Type @ to mention someone.', 'required' => true]); ?>
                    <div id="mention-suggestions" data-mention-suggestions hidden></div>
                    <div class="mention-picker-fallback">
                        <?php selectField('Mention staff', 'mentions', $people, attributes: ['multiple' => true, 'data-array' => true]); ?>
                    </div>
                </div>
                <button type="submit"><?php icon('Send'); ?> Send</button>
                <?php actionEnd(); ?>
            <?php endif; ?>
        </section>
        <section id="task-panel-timelogs" data-task-panel="timelogs" class="workspace-panel task-panel">
            <h2 class="visually-hidden">Time logs</h2>
            <?php if ($permissions['can_work'] && $live): ?>
                <?php actionStart($action('log_time'), attributes: ['class' => 'task-action task-time-form', 'data-time-form' => true]); ?>
                <div class="task-time-quick" role="group" aria-label="Quick durations">
                    <?php foreach ([15, 30, 45, 60, 120, 240] as $minutes): ?>
                        <button type="button" data-minutes="<?= e($minutes) ?>" aria-pressed="<?= $minutes === 60 ? 'true' : 'false' ?>"><?= e($minutes < 60 ? $minutes.'m' : ($minutes / 60).'h') ?></button>
                    <?php endforeach; ?>
                </div>
                <div class="task-time-fields">
                    <input name="work_date" type="date" value="<?= e($today) ?>" max="<?= e($today) ?>" aria-label="Work date" required>
                    <input name="minutes" type="number" min="1" max="1440" value="60" aria-label="Minutes" required>
                    <input name="note" aria-label="What did you do" placeholder="What did you do?">
                    <label class="check-row"><input name="is_billable" type="checkbox" value="1" checked data-boolean> Billable</label>
                    <button type="submit">Log time</button>
                </div>
                <?php actionEnd(); ?>
            <?php endif; ?>
            <p class="task-time-total">Total on this task: <strong><?= e($duration($totalMinutes)) ?></strong></p>
            <ul class="task-time-list">
                <?php if (!$task['time_logs']): ?><li class="task-panel-empty">No time logged.</li><?php endif; ?>
                <?php foreach ($task['time_logs'] as $entry): ?>
                    <li>
                        <div class="task-time-row">
                            <span><strong><?= e($entry['user_name']) ?></strong> · <?= e(firmDate($entry['work_date'], $firm)) ?><?php if ($entry['note']): ?> — <?= e($entry['note']) ?><?php endif; ?>
                                <?php if (!$entry['is_billable']): ?><span class="chip chip-outline">Non-billable</span><?php endif; ?></span>
                            <strong class="task-time-minutes"><?= e($duration((int) $entry['minutes'])) ?></strong>
                        </div>
                        <?php if ($entry['can_edit']): ?>
                            <details class="task-time-edit"><summary aria-label="Edit time entry" title="Edit time entry"><?php icon('Pencil'); ?></summary>
                                <?php
                                $logUrl = $http->url('/api/v1/tasks/time-logs/'.$entry['id']);
                                actionStart($logUrl, 'PATCH', attributes: ['class' => 'settings-form task-action task-time-edit-form']);
                                inputField('Work date', 'work_date', $entry['work_date'], ['id' => 'work_date-'.$entry['id'], 'type' => 'date', 'required' => true]);
                                inputField('Minutes', 'minutes', $entry['minutes'], ['id' => 'minutes-'.$entry['id'], 'type' => 'number', 'min' => 1, 'max' => 1440, 'required' => true]);
                                inputField('Note', 'note', $entry['note'], ['id' => 'note-'.$entry['id']]);
                                checkboxField('Billable', 'is_billable', $entry['is_billable'], ['id' => 'is_billable-'.$entry['id']]);
                                actionEnd('Save time entry');
                                actionStart($logUrl, 'DELETE', attributes: ['data-confirm' => 'Delete this time entry?', 'class' => 'task-action task-inline-form']);
                                actionEnd('Delete time entry', ['class' => 'btn-sm btn-danger-text']);
                                ?>
                            </details>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <section id="task-panel-history" data-task-panel="history" class="workspace-panel task-panel">
            <h2 class="visually-hidden">History</h2>
            <?php if (!$history): ?><p class="task-panel-empty">No changes yet.</p><?php endif; ?>
            <ol class="task-timeline">
                <?php foreach ($history as $entry): ?>
                    <li>
                        <p class="task-timeline-text"><strong><?= e($entry['who']) ?></strong> <?= e($entry['text']) ?>
                            <?php if ($entry['kind'] && !in_array($entry['kind'], ['manual', 'status'], true)): ?><span class="chip"><?= e(str_replace('_', ' ', $entry['kind'])) ?></span><?php endif; ?></p>
                        <?php if ($entry['reason']): ?><p class="task-timeline-reason">Reason: <?= e($entry['reason']) ?></p><?php endif; ?>
                        <p class="task-timeline-time"><?php icon('History'); ?><?= e(firmDate($entry['at'], $firm, true)) ?></p>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    </div>
</div>
