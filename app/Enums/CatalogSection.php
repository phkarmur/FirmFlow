<?php

namespace App\Enums;

use App\Models\ComplianceEvent;
use App\Models\Milestone;
use App\Models\PendingIssueLabel;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\TaskType;
use App\Models\TaskTypeTodoTemplate;

enum CatalogSection: string
{
    case Categories = 'categories';
    case Services = 'services';
    case TaskTypes = 'task-types';
    case Checklists = 'todo-templates';
    case Milestones = 'milestones';
    case IssueLabels = 'issue-labels';
    case Calendar = 'compliance-calendar';

    public function model(): string
    {
        return match ($this) {
            self::Categories => ServiceCategory::class,
            self::Services => Service::class,
            self::TaskTypes => TaskType::class,
            self::Checklists => TaskTypeTodoTemplate::class,
            self::Milestones => Milestone::class,
            self::IssueLabels => PendingIssueLabel::class,
            self::Calendar => ComplianceEvent::class,
        };
    }

    public function parent(): ?self
    {
        return match ($this) {
            self::Services => self::Categories,
            self::TaskTypes => self::Services,
            self::Checklists, self::Milestones => self::TaskTypes,
            default => null,
        };
    }

    public function parentField(): ?string
    {
        return match ($this) {
            self::Services => 'category',
            self::TaskTypes => 'service',
            self::Checklists, self::Milestones => 'task_type',
            default => null,
        };
    }
}
