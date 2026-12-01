    <div class="page-heading">
        <h2>{{ $type->name }}</h2>
        @if ($canManage)<a class="action-link" href="{{ route('services.edit', ['section' => 'task-types', 'id' => $type->id]) }}" data-open-dialog="catalog-editor">Edit task type</a>@endif
    </div>
    <x-theme::card>
        <dl class="detail-list">
            <div><dt>Service</dt><dd>{{ $type->service->category->name }} → {{ $type->service->name }}</dd></div>
            <div><dt>Code</dt><dd>{{ $type->code ?: '—' }}</dd></div>
            <div><dt>Recurrence</dt><dd>{{ str_replace('_', ' ', ucfirst($type->recurrence)) }}</dd></div>
            <div><dt>Period</dt><dd>{{ ucfirst($type->period_kind) }}</dd></div>
        </dl>
    </x-theme::card>
    @if ($canManage)
        <x-theme::card>
            @include('frontend.services.form', $typeFields + ['inline' => true])
        </x-theme::card>
    @endif
    @foreach (['milestones' => ['Milestones', 'milestones', $type->milestones], 'todos' => ['Checklist', 'todo-templates', $type->todoTemplates]] as $action => [$heading, $section, $items])
        <x-theme::card :heading="$heading">
            <ol>
                @foreach ($items as $item)
                    <li>
                        {{ $item->name ?? $item->text }}
                        @if ($canManage)
                            <a href="{{ route('services.edit', ['section' => $section, 'id' => $item->id]) }}" data-open-dialog="catalog-editor">Edit</a>
                            @foreach ([-1 => 'Move up', 1 => 'Move down'] as $direction => $caption)
                                @php
                                    $position = $loop->parent->index;
                                    $destination = $position + $direction;
                                @endphp
                                @if ($destination >= 0 && $destination < $items->count())
                                    @php
                                        $order = $items->pluck('id')->values()->all();
                                        [$order[$position], $order[$destination]] = [$order[$destination], $order[$position]];
                                    @endphp
                                    <form class="catalog-row-action" action="{{ route('api.catalog.reorder', ['id' => $type->id, 'items' => $action]) }}" method="post" data-api-form data-reload>
                                        @foreach ($order as $orderId)<input type="hidden" name="ids" value="{{ $orderId }}" data-array>@endforeach
                                        <button type="submit" class="secondary-link" aria-label="{{ $caption }} {{ $item->name ?? $item->text }}">{{ $direction < 0 ? '↑' : '↓' }}</button>
                                        <span role="status" data-form-status></span>
                                    </form>
                                @endif
                            @endforeach
                        @endif
                    </li>
                @endforeach
            </ol>
            @if ($items->isEmpty())<p>No items yet.</p>@endif
            @if ($canManage)
                <a href="{{ route('services.new', ['section' => $section, 'parent' => $type->id]) }}" data-open-dialog="catalog-editor">Add {{ $action === 'milestones' ? 'milestone' : 'checklist item' }}</a>
                @if ($items->count() > 1)
                    <details>
                        <summary>Change order</summary>
                        <form class="settings-form" action="{{ route('api.catalog.reorder', ['id' => $type->id, 'items' => $action]) }}" method="post" data-api-form data-reload>
                            @foreach ($items as $item)
                                <label>{{ $item->name ?? $item->text }}
                                    <input type="number" data-order-id="{{ $item->id }}" value="{{ $loop->iteration }}" min="1" max="{{ $items->count() }}" required>
                                </label>
                            @endforeach
                            <x-button>Save order</x-button>
                            <p role="status" data-form-status></p>
                        </form>
                    </details>
                @endif
            @endif
        </x-theme::card>
    @endforeach
