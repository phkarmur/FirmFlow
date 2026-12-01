<?php

return [
    'name' => env('FIRMFLOW_THEME', 'default'),
    'logo' => env('FIRMFLOW_LOGO'),
    'favicon' => env('FIRMFLOW_FAVICON'),
    'primary_color' => '#047857',
    'secondary_color' => '#0f172a',
    'mode' => 'light',
    'header' => ['show_firm_name' => true],
    'footer' => ['text' => null],
    'sidebar' => ['label' => 'Main navigation'],
    'navigation' => [
        ['label' => 'Dashboard', 'route' => 'dashboard.index', 'icon' => 'LayoutDashboard'],
        ['label' => 'Tasks', 'route' => 'tasks.index', 'icon' => 'CheckSquare'],
        ['label' => 'Clients', 'route' => 'clients.index', 'icon' => 'Users'],
        ['label' => 'Service Catalog', 'route' => 'services.index', 'icon' => 'FolderTree'],
        ['label' => 'Bulk & Recurring', 'route' => 'batches.index', 'icon' => 'Repeat', 'admin' => true],
        ['label' => 'Reports & Analytics', 'route' => 'reports.index', 'icon' => 'BarChart3', 'admin' => true],
        ['label' => 'Team Members', 'route' => 'team.index', 'icon' => 'UserCheck', 'admin' => true],
        ['label' => 'Settings', 'route' => 'settings.index', 'icon' => 'Settings', 'admin' => true],
    ],
];
