    @php
        $id = $task->id;
        $live = $task->status !== 'deleted';
        $today = \App\Helpers\FirmDate::today($task->firm->timezone)->toDateString();
        $mandatory = $task->todos->where('is_mandatory', true)->where('is_done', false)->count();
        $pending = $task->milestoneProgress->where('status', 'pending')->count();
        $blocking = $task->issues->where('status', 'open')->filter(fn ($issue) => $issue->label->blocks_completion)->count();
    @endphp
    <div class="task-detail-banner" data-task-banner>
        <div class="task-detail-meta">
            <span class="task-number"><span data-task-number>{{ $task->task_number }}</span> <button type="button" data-copy-task-number aria-label="Copy task number">Copy</button></span>
            <x-badge :tone="$task->status === 'completed' ? 'positive' : 'neutral'">{{ ucwords(str_replace('_', ' ', $task->status)) }}</x-badge>
            <x-badge>{{ $task->task_type_name_snapshot }}</x-badge>
            <span>{{ $task->period?->label ?? $task->financialYear?->label ?? 'No period' }}
                @if ($task->taskType->uses_assessment_year && $task->financialYear) · AY {{ $task->financialYear->assessmentYearLabel() }} @endif
            </span>
            @if ($task->priority === 'high')<x-badge class="task-priority-badge">High priority</x-badge>@endif
        </div>
        <h1>{{ $task->title }}</h1>
        <p>{{ $task->client->name }} @if($task->client->pan_masked) · PAN {{ $task->client->pan_masked }} @endif @if($task->client->gstin) · GSTIN {{ $task->client->gstin }} @endif</p>
        <div class="task-detail-top-actions">
            @if ($permissions['can_complete'] && in_array('completed', $statuses, true))
                <x-task-action :endpoint="route('api.tasks.change_status', $id)">
                    <input type="hidden" name="version" value="{{ $task->version }}">
                    <input type="hidden" name="status" value="completed">
                    <x-button>Mark completed</x-button>
                </x-task-action>
            @endif
            <a class="secondary-link" href="{{ route('tasks.print', [$id, 'print' => '1']) }}" target="_blank" rel="noopener" aria-label="Print or save task as PDF">Print / PDF</a>
        </div>
    </div>
    @if (in_array($task->status, ['not_started', 'in_process', 'on_hold'], true) && ($mandatory || $pending || $blocking))
        <p class="task-completion-banner"><strong>Before completing:</strong>
            {{ collect([$pending ? $pending.' milestone(s)' : null, $mandatory ? $mandatory.' mandatory to-do(s)' : null, $blocking ? $blocking.' blocking issue(s)' : null])->filter()->implode(', ') }} still open.
        </p>
    @endif
    <section class="task-detail-summary" data-task-summary aria-labelledby="task-summary-heading">
        <h2 id="task-summary-heading">Task details</h2>
        <dl class="task-summary-grid">
            <div>
                <dt>Due date</dt>
                <dd>@include('frontend.tasks.due-chip', ['today' => $today, 'actor' => auth()->user()])</dd>
                <small>{{ $task->due_date_source === 'manual' ? 'Set by hand' : 'Based on a due-date rule' }}</small>
            </div>
            <div><dt>Assigned to</dt><dd>{{ $task->assignedUser?->full_name ?? 'Unassigned pool' }}</dd></div>
            <div><dt>Leader</dt><dd>{{ $task->leaderUser?->full_name ?? '—' }}</dd></div>
            <div><dt>Manager</dt><dd>{{ $task->managerUser?->full_name ?? '—' }}</dd></div>
        </dl>
        <dl class="task-summary-meta">
            <div><dt>Priority</dt><dd>{{ ucfirst($task->priority) }}</dd></div>
            <div><dt>Billing</dt><dd>{{ ucfirst($task->billing_state) }}</dd></div>
        </dl>
        <div class="task-summary-members">
            <h3>Members</h3>
            <div class="task-summary-chips">
                @if ($task->members->whereNull('removed_at')->isEmpty())<span class="muted">None</span>@endif
                @foreach ($task->members->whereNull('removed_at') as $member)
                    <div class="task-summary-member">{{ $member->user->full_name }}
                        @if ($permissions['can_reassign'])
                            <x-task-action :endpoint="route('api.tasks.member', ['id' => $id, 'operation' => 'remove'])" data-confirm="Remove this task member?">
                                <input type="hidden" name="user_id" value="{{ $member->user_id }}">
                                <x-button aria-label="Remove {{ $member->user->full_name }}">&times;</x-button>
                            </x-task-action>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
        @if ($task->description)
            <div class="task-summary-notes"><h3>Notes</h3><p class="preserve-lines">{{ $task->description }}</p></div>
        @endif
        @if ($task->on_hold_reason)
            <p class="task-summary-hold"><strong>On hold</strong> · {{ $task->on_hold_reason }}</p>
        @endif
        <div class="task-summary-actions">
            @if ($permissions['can_pickup'])
                <x-task-action :endpoint="route('api.tasks.pickup', $id)"><x-button>Pick up task</x-button></x-task-action>
            @endif
            @if ($permissions['can_edit'] && $live)
                <details><summary>Edit task</summary>
                    <x-task-action :endpoint="route('api.tasks.update', $id)" method="PATCH">
                        <input type="hidden" name="version" value="{{ $task->version }}">
                        <x-forms.input label="Title" name="title" :value="$task->title" maxlength="255" required />
                        <x-forms.textarea label="Description" name="description" :value="$task->description" />
                        <x-forms.select label="Priority" name="priority"><option value="normal">Normal</option><option value="high" @selected($task->priority === 'high')>High</option></x-forms.select>
                        <x-forms.input label="Due date" name="due_date" type="date" :value="$task->due_date->toDateString()" required />
                        <x-forms.input label="Start date" name="start_date" type="date" :value="$task->start_date?->toDateString()" data-nullable />
                        <x-button>Save task</x-button>
                    </x-task-action>
                </details>
            @endif
            @if ($live && $permissions['can_change_status'] && ($task->status !== 'completed' || $permissions['can_reopen']))
                <details><summary>Change status</summary>
                    <x-task-action :endpoint="route('api.tasks.change_status', $id)">
                        <input type="hidden" name="version" value="{{ $task->version }}">
                        <x-forms.select label="New status" name="status" required>
                            @foreach ($statuses as $status)
                                @if ($status !== 'deleted' && ($status !== 'completed' || $permissions['can_complete']))
                                    <option value="{{ $status }}">{{ ucwords(str_replace('_', ' ', $status)) }}</option>
                                @endif
                            @endforeach
                        </x-forms.select>
                        <x-forms.input name="on_hold_reason" label="Reason if placing on hold" />
                        <x-button>Change status</x-button>
                    </x-task-action>
                </details>
            @endif
            @if ($permissions['can_reassign'] && $live)
                <details><summary>Reassign role</summary>
                    <x-task-action :endpoint="route('api.tasks.reassign', $id)">
                        <input type="hidden" name="version" value="{{ $task->version }}">
                        <x-forms.select label="Role" name="field"><option value="assigned">Assigned user</option><option value="leader">Leader</option><option value="manager">Manager</option></x-forms.select>
                        <x-forms.select label="New user" name="new_user_id" data-nullable>
                            <option value="">Unassigned</option>
                            @foreach ($staff as $person)<option value="{{ $person->id }}">{{ $person->full_name }}</option>@endforeach
                        </x-forms.select>
                        <x-forms.input name="reason" label="Reason" minlength="3" required />
                        <x-button>Reassign</x-button>
                    </x-task-action>
                </details>
                <details><summary>Add member</summary>
                    <x-task-action :endpoint="route('api.tasks.member', ['id' => $id, 'operation' => 'add'])">
                        <x-forms.select label="Staff member" name="user_id" required>
                            @foreach ($staff as $person)<option value="{{ $person->id }}">{{ $person->full_name }}</option>@endforeach
                        </x-forms.select>
                        <x-button>Add member</x-button>
                    </x-task-action>
                </details>
            @endif
            @if ($permissions['can_delete'] && $live)
                <details class="task-summary-delete"><summary>Delete task</summary>
                    <x-task-action :endpoint="route('api.tasks.destroy', $id)" method="DELETE" :reload="false" :data-redirect="route('tasks.index')" data-confirm="Delete this task?">
                        <input type="hidden" name="version" value="{{ $task->version }}">
                        <x-forms.input name="reason" label="Reason for deletion" required />
                        <x-button>Delete task</x-button>
                    </x-task-action>
                </details>
            @endif
        </div>
    </section>
    <div class="task-tab-container" data-task-tabs>
        <nav class="task-tab-list" aria-label="Task information">
            @foreach (['milestones' => ['Milestones', $task->milestoneProgress->count()], 'todos' => ['Checklist', $task->todos->count()],
                'issues' => ['Issues', $task->issues->where('status', 'open')->count()], 'comments' => ['Comments', $task->comments->count()],
                'files' => ['Files', $task->attachments->whereNull('deleted_at')->count()], 'timelogs' => ['Time', $task->timeLogs->count()],
                'history' => ['History', $task->statusLogs->count() + $task->assignmentLogs->count()]] as $panel => [$caption, $count])
                @if ($panel !== 'files' || $permissions['can_work'])
                    <button type="button" data-task-tab="{{ $panel }}">{{ $caption }} <span class="task-tab-count">{{ $count }}</span></button>
                @endif
            @endforeach
        </nav>
        <div class="task-panel-viewport" data-task-panel-viewport>
            <x-theme::card heading="Milestones" id="task-panel-milestones" data-task-panel="milestones">
                @forelse ($task->milestoneProgress->sortBy('milestone.sort_order') as $progress)
                    <div class="task-detail-item">
                        <strong>{{ $progress->milestone->name }}</strong> <x-badge>{{ ucfirst($progress->status) }}</x-badge>
                        @if ($progress->status === 'pending' && $live && $task->status !== 'completed' && ($permissions['is_admin'] || array_intersect($permissions['roles'], $progress->milestone->can_be_completed_by ?: ['assigned','leader','manager'])))
                            <x-task-action :endpoint="route('api.tasks.tick_milestone', $id)">
                                <input type="hidden" name="milestone_id" value="{{ $progress->milestone_id }}">
                                <input type="hidden" name="version" value="{{ $task->version }}">
                                <x-button>Complete milestone</x-button>
                            </x-task-action>
                        @endif
                    </div>
                @empty
                    <p>No milestones.</p>
                @endforelse
            </x-theme::card>

            <x-theme::card heading="Checklist" id="task-panel-todos" data-task-panel="todos">
                @forelse ($task->todos as $todo)
                    <div class="task-detail-item">{{ $todo->text }}
                        @if ($todo->is_mandatory)<x-badge>Required</x-badge>@endif
                        @if ($permissions['can_work'] && $live && $task->status !== 'completed')
                            <x-task-action :endpoint="route('api.tasks.toggle_todo', $id)">
                                <input type="hidden" name="todo_id" value="{{ $todo->id }}">
                                <x-button>{{ $todo->is_done ? 'Mark open' : 'Mark done' }}</x-button>
                            </x-task-action>
                        @else
                            <x-badge>{{ $todo->is_done ? 'Done' : 'Open' }}</x-badge>
                        @endif
                    </div>
                @empty
                    <p>No checklist items.</p>
                @endforelse
            </x-theme::card>

            <x-theme::card heading="Issues" id="task-panel-issues" data-task-panel="issues">
                @forelse ($task->issues as $issue)
                    <div class="task-detail-item">
                        <strong>{{ $issue->label->name }}</strong> <x-badge>{{ ucfirst($issue->status) }}</x-badge>
                        <p>{{ $issue->detail }}</p>
                        @if ($issue->status === 'open' && $permissions['can_work'])
                            <x-task-action :endpoint="route('api.tasks.resolve_issue', $id)">
                                <input type="hidden" name="issue_id" value="{{ $issue->id }}">
                                <label>Resolution note <input name="note"></label>
                                <x-button>Resolve issue</x-button>
                            </x-task-action>
                        @endif
                    </div>
                @empty
                    <p>No issues.</p>
                @endforelse
                @if ($permissions['can_work'] && $live)
                    <details><summary>Raise issue</summary>
                        <x-task-action :endpoint="route('api.tasks.raise_issue', $id)">
                            <x-forms.select label="Issue label" name="label_id" required>
                                <option value="">Choose a label</option>
                                @foreach ($labels as $label)<option value="{{ $label->id }}">{{ $label->name }}</option>@endforeach
                            </x-forms.select>
                            <x-forms.textarea label="Details" name="detail" />
                            <x-forms.input label="Issue due date" name="due_date" type="date" data-nullable />
                            <x-button>Raise issue</x-button>
                        </x-task-action>
                    </details>
                @endif
            </x-theme::card>

            @if ($permissions['can_work'])
                <x-theme::card heading="Attachments" id="task-panel-files" data-task-panel="files">
                    @forelse ($task->attachments->whereNull('deleted_at') as $attachment)
                        <div class="task-detail-item">
                            <a href="{{ route('api.tasks.attachments.download', ['id' => $id, 'attachment' => $attachment->id]) }}">{{ $attachment->file_name }}</a>
                            @if ($permissions['is_admin'] || $attachment->uploaded_by_id === auth()->id())
                                <x-task-action :endpoint="route('api.tasks.delete_attachment', $id)" data-confirm="Remove this attachment?">
                                    <input type="hidden" name="attachment_id" value="{{ $attachment->id }}">
                                    <x-button>Remove</x-button>
                                </x-task-action>
                            @endif
                        </div>
                    @empty
                        <p>No attachments.</p>
                    @endforelse
                    @if ($live)
                        <x-task-action :endpoint="route('api.tasks.upload_attachment', $id)" enctype="multipart/form-data" data-task-file-form>
                            <label class="task-file-drop" data-task-file-drop>
                                <span>Drop a file here or click to choose</span>
                                <input type="file" name="file" class="visually-hidden" accept=".pdf,.jpg,.jpeg,.png,.xlsx,.xls,.csv,.docx,.doc,.zip,.json,.txt" required>
                            </label>
                            <noscript><x-button>Upload</x-button></noscript>
                        </x-task-action>
                    @endif
                </x-theme::card>
            @endif

            <x-theme::card heading="Comments" id="task-panel-comments" data-task-panel="comments">
                @forelse ($task->comments as $comment)
                    <article class="task-detail-item"><strong>{{ $comment->user?->full_name ?? 'System' }}</strong>
                        <small>{{ \App\Helpers\FirmDate::display($comment->created_at, $task->firm, true) }}</small>
                        <div class="preserve-lines">{{ $comment->body }}</div>
                    </article>
                @empty
                    <p>No comments.</p>
                @endforelse
                @if ($permissions['can_work'] && $live)
                    <x-task-action :endpoint="route('api.tasks.add_comment', $id)">
                        <div class="mention-field" data-mention-field>
                            <x-forms.textarea label="Comment" name="body" maxlength="10000" placeholder="Write a comment. Type @ to mention someone." required />
                            <div id="mention-suggestions" data-mention-suggestions hidden></div>
                            <div class="mention-picker-fallback">
                                <x-forms.select label="Mention staff" name="mentions" multiple data-array>
                                    @foreach ($staff as $person)<option value="{{ $person->id }}">{{ $person->full_name }}</option>@endforeach
                                </x-forms.select>
                            </div>
                        </div>
                        <x-button>Post comment</x-button>
                    </x-task-action>
                @endif
            </x-theme::card>
            <x-theme::card heading="Time logs" id="task-panel-timelogs" data-task-panel="timelogs">
                @forelse ($task->timeLogs as $entry)
                    <div class="task-detail-item">{{ $entry->user->full_name }} · {{ $entry->minutes }} min · {{ \App\Helpers\FirmDate::display($entry->work_date, $task->firm) }}</div>
                    @if (in_array($entry->id, $editableTimeLogs, true))
                        <details class="task-detail-item">
                            <summary>Edit time entry</summary>
                            <x-task-action :endpoint="route('api.tasks.time.update', $entry->id)" method="PATCH">
                                <x-forms.input name="work_date" :id="'work_date-'.$entry->id" label="Work date" type="date" :value="$entry->work_date->toDateString()" required />
                                <x-forms.input name="minutes" :id="'minutes-'.$entry->id" label="Minutes" type="number" min="1" max="1440" :value="$entry->minutes" required />
                                <x-forms.checkbox name="is_billable" :id="'is_billable-'.$entry->id" label="Billable" :checked="$entry->is_billable" data-boolean />
                                <x-forms.input name="note" :id="'note-'.$entry->id" label="Note" :value="$entry->note" />
                                <x-button>Save time entry</x-button>
                            </x-task-action>
                            <x-task-action :endpoint="route('api.tasks.time.destroy', $entry->id)" method="DELETE" data-confirm="Delete this time entry?">
                                <x-button>Delete time entry</x-button>
                            </x-task-action>
                        </details>
                    @endif
                @empty
                    <p>No time logged.</p>
                @endforelse
                @if ($permissions['can_work'] && $live)
                    <x-task-action :endpoint="route('api.tasks.log_time', $id)">
                        <x-forms.input name="work_date" label="Work date" type="date" :value="\App\Helpers\FirmDate::today($task->firm->timezone)->toDateString()" required />
                        <x-forms.input name="minutes" label="Minutes" type="number" min="1" max="1440" required />
                        <x-forms.checkbox name="is_billable" label="Billable" checked data-boolean />
                        <x-forms.input name="note" label="Note" />
                        <x-button>Log time</x-button>
                    </x-task-action>
                @endif
            </x-theme::card>
            <x-theme::card heading="History" id="task-panel-history" data-task-panel="history">
                @foreach ($task->statusLogs as $entry)
                    <p>{{ ucwords(str_replace('_', ' ', $entry->old_status)) }} → {{ ucwords(str_replace('_', ' ', $entry->new_status)) }} · {{ $entry->changedBy?->full_name ?? 'System' }}</p>
                @endforeach
                @foreach ($task->assignmentLogs as $entry)
                    <p>{{ ucfirst(str_replace('_', ' ', $entry->field)) }} · {{ $entry->newUser?->full_name ?? 'Unassigned' }} · {{ $entry->changedBy?->full_name ?? 'System' }}</p>
                @endforeach
            </x-theme::card>
        </div>
    </div>
