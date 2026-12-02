<?php

declare(strict_types=1);

namespace FirmFlow;

enum CatalogSection: string
{
    case Categories = 'categories';
    case Services = 'services';
    case TaskTypes = 'task-types';
    case Milestones = 'milestones';
    case Checklists = 'todo-templates';
    case IssueLabels = 'issue-labels';
    case Calendar = 'compliance-calendar';

    public function table(): string
    {
        return 'services_'.match ($this) {
            self::Categories => 'servicecategory',
            self::Services => 'service',
            self::TaskTypes => 'tasktype',
            self::Milestones => 'milestone',
            self::Checklists => 'tasktypetodotemplate',
            self::IssueLabels => 'pendingissuelabel',
            self::Calendar => 'complianceevent',
        };
    }

    public function parent(): ?self
    {
        return match ($this) {
            self::Services => self::Categories,
            self::TaskTypes => self::Services,
            self::Milestones, self::Checklists => self::TaskTypes,
            default => null,
        };
    }

    public function parentField(): ?string
    {
        return match ($this) {
            self::Services => 'category',
            self::TaskTypes => 'service',
            self::Milestones, self::Checklists => 'task_type',
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Categories => 'Category',
            self::Services => 'Service',
            self::TaskTypes => 'Task type',
            self::Milestones => 'Milestone',
            self::Checklists => 'Checklist item',
            self::IssueLabels => 'Issue label',
            self::Calendar => 'Calendar event',
        };
    }

    public function order(): string
    {
        return match ($this) {
            self::Categories, self::Services => 'sort_order, name, id',
            self::Milestones, self::Checklists => 'sort_order, id',
            self::Calendar => 'sort_order, title, id',
            default => 'name, id',
        };
    }
}
