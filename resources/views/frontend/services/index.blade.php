@extends('layouts.frontend')
@section('title', 'Service catalogue')
@section('content')
    <div class="page-heading workbench-heading">
        <div>
            <h1>Service catalogue</h1>
            <p class="muted">The kinds of work the firm does, with the rules each new task gets. Changes apply to new tasks only.</p>
        </div>
        <div class="workbench-actions">
            <a class="secondary-link" href="{{ route('services.calendar') }}">Compliance calendar</a>
            @if ($canManage)
                <a class="action-link" href="{{ route('services.new', ['section' => 'categories', 'position' => $categories->total()]) }}" data-open-dialog="catalog-editor" data-dialog-title="Add category">+ Category</a>
            @endif
        </div>
    </div>
    <div data-catalog-tabs data-tab-history>
        <nav class="task-tab-list" aria-label="Service catalogue">
            <a href="#catalog-panel-tree" data-catalog-tab="tree"><x-theme::icon name="FolderTree" /> Service tree</a>
            <a href="#catalog-panel-labels" data-catalog-tab="labels">Issue labels</a>
        </nav>
        @unless ($canManage)<p class="workbench-warning">You can view the catalogue. Only admins can change it.</p>@endunless
        <div id="catalog-panel-tree" class="catalog-workspace" data-catalog-panel="tree">
            <nav class="workspace-panel catalog-tree" aria-label="Service tree">
                @forelse ($categories as $category)
                    <div class="catalog-category-heading">
                        <strong @unless ($category->is_active) class="catalog-inactive" @endunless>{{ $category->name }}</strong>
                        @if ($canManage)
                            <span>
                                <a href="{{ route('services.new', ['section' => 'services', 'parent' => $category->id, 'position' => $category->services->count()]) }}" aria-label="Add service to {{ $category->name }}" data-open-dialog="catalog-editor" data-dialog-title="Add service">+</a>
                                <a href="{{ route('services.edit', ['section' => 'categories', 'id' => $category->id]) }}" data-open-dialog="catalog-editor" data-dialog-title="Edit category">Edit</a>
                            </span>
                        @endif
                    </div>
                    @foreach ($category->services as $service)
                        <div class="catalog-service">
                            <div class="catalog-service-heading">
                                <strong @unless ($service->is_active) class="catalog-inactive" @endunless>{{ $service->name }}</strong>
                                @if ($canManage)
                                    <span>
                                        <a href="{{ route('services.new', ['section' => 'task-types', 'parent' => $service->id]) }}" aria-label="Add task type to {{ $service->name }}" data-open-dialog="catalog-editor" data-dialog-title="Add task type">+</a>
                                        <a href="{{ route('services.edit', ['section' => 'services', 'id' => $service->id]) }}" data-open-dialog="catalog-editor" data-dialog-title="Edit service">Edit</a>
                                    </span>
                                @endif
                            </div>
                            @foreach ($service->taskTypes as $type)
                                <a class="catalog-type @unless($type->is_active) catalog-inactive @endunless" href="{{ route('services.index', ['task_type' => $type->id, 'page' => $categories->currentPage()]) }}" @if($selectedType?->id === $type->id) aria-current="true" @endif>
                                    <span>{{ $type->name }}</span><code>{{ $type->code }}</code>
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                @empty
                    <p>No categories yet.</p>
                @endforelse
                <x-theme::pagination :pages="$categories" label="Service pages" />
            </nav>
            <section class="workspace-panel catalog-selection">
                @if ($selectedType)
                    @include('frontend.services.task-type-panel', ['type' => $selectedType])
                @else
                    <p class="muted">Select a task type on the left to see or change its rules.</p>
                @endif
            </section>
        </div>
        <section id="catalog-panel-labels" data-catalog-panel="labels">
            <x-theme::table>
                <caption>
                    <div class="page-heading">
                        <span>Reasons a task is stuck. “Waiting on client” labels feed the client-side counts.</span>
                        @if ($canManage)<a class="action-link" href="{{ route('services.new', 'issue-labels') }}" data-open-dialog="catalog-editor" data-dialog-title="Add issue label">+ Label</a>@endif
                    </div>
                </caption>
                <thead><tr><th>Label</th><th>Waiting on client</th><th>Blocks completion</th><th>Active</th>@if ($canManage)<th>Actions</th>@endif</tr></thead>
                <tbody>
                    @foreach ($labels as $label)
                        @if ($label->is_active || $canManage)
                            <tr><td>{{ $label->name }}</td><td>{{ $label->is_client_side ? 'Yes' : 'No' }}</td><td>{{ $label->blocks_completion ? 'Yes' : 'No' }}</td><td>{{ $label->is_active ? 'Yes' : 'No' }}</td>
                                @if ($canManage)<td><a href="{{ route('services.edit', ['section' => 'issue-labels', 'id' => $label->id]) }}" data-open-dialog="catalog-editor" data-dialog-title="Edit issue label">Edit</a></td>@endif
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </x-theme::table>
        </section>
    </div>
    @if ($canManage)<x-workbench-dialog id="catalog-editor" heading="Edit catalogue" class="workbench-wide" />@endif
@endsection
