<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class PracticeReports
{
    public const LABELS = [
        'employees'=>'Staff workload','service-staff'=>'Service × staff','clients'=>'Clients','task-types'=>'Task types',
        'issues'=>'Pending issues','performers'=>'Staff activity','activity'=>'Created / completed / deleted','timelogs'=>'Time logs',
        'assignment-changes'=>'Assignment changes','deleted'=>'Deleted tasks','inactive-staff-tasks'=>'Tasks of inactive staff','audit-log'=>'Audit log',
        'billing-services'=>'Billing by service',
    ];
    public const TILES = ['pending','not_started','in_process','on_hold','priority_high','due_today','due_in_7_days','overdue',
        'long_due','with_issues','waiting_on_client','completed','completed_fy','completed_this_month','unbilled','unassigned'];
    public const EXPORTS = ['employees'=>'employee_report.csv','timelogs'=>'time_logs.csv','clients'=>'client_task_report.csv',
        'service-staff'=>'service_staff_grid.csv','issues'=>'issues.csv','performers'=>'staff_activity.csv','audit-log'=>'audit_log.csv',
        'billing-services'=>'billing_by_service.csv'];

    private readonly DateTimeImmutable $today;
    private readonly bool $admin;

    public function __construct(private readonly PDO $db,private readonly array $firm,private readonly array $actor,private readonly array $input)
    {
        $this->today=new DateTimeImmutable('today',new DateTimeZone($firm['timezone']));
        $this->admin=Auth::isAdmin($actor);
    }

    public function run(string $name,bool $export=false): array
    {
        if (!$this->admin && !in_array($name,['employees','timelogs','dashboard/my'],true)) {
            throw new RequestProblem(403,['detail'=>'You do not have permission to perform this action.']);
        }
        return match($name) {
            'dashboard/office'=>$this->office(),'dashboard/my'=>$this->mine(),
            'employees'=>$this->employees(),'clients'=>$this->clients($export),'task-types'=>$this->types(),
            'timelogs'=>$this->timeLogs($export),'activity'=>$this->activity(),'deleted','inactive-staff-tasks'=>$this->taskRows($name==='deleted'),
            'assignment-changes'=>$this->assignments(),'service-staff'=>$this->grid(),'issues'=>$this->issues($export),
            'performers'=>$this->performers(),'audit-log'=>$this->audit($export),'billing-services'=>$this->billingServices(),
            default=>throw new RequestProblem(404,['detail'=>'Not found.']),
        };
    }

    private function office(): array
    {
        $fy=$this->value('fy_id');
        $counts=[];
        foreach (self::TILES as $tile) {
            [$where,$values]=$this->tile($tile);
            $counts[$tile]=$this->count('FROM tasks_task t WHERE t.firm_id=? AND t.status<>\'deleted\' AND '.$where.($fy ? ' AND t.fy_id=?' : ''),
                [$this->firm['id'],...$values,...($fy ? [$fy] : [])]);
        }
        return $counts+['with_pending_issues'=>$counts['with_issues'],'unassigned_pool'=>$counts['unassigned']];
    }

    private function mine(): array
    {
        $result=[];
        foreach (['my_pending'=>'pending','my_priority'=>'priority_high','my_due_today'=>'due_today','my_due_7_days'=>'due_in_7_days',
            'my_overdue'=>'overdue','my_with_issues'=>'with_issues','my_completed_this_month'=>'completed_this_month'] as $key=>$tile) {
            $result[$key]=$this->grouped($tile,'assigned')[$this->actor['id']] ?? 0;
        }
        $roles=[];
        foreach (['assigned','leader','manager','member'] as $role) {
            $roles[$role]=$this->grouped('pending',$role)[$this->actor['id']] ?? 0;
        }
        [$where,$values]=$this->tile('unassigned');
        return $result+['by_role'=>$roles,'unassigned_available_to_pickup'=>$this->firm['allow_pickup']
            ? $this->count('FROM tasks_task t WHERE t.firm_id=? AND '.$where,[$this->firm['id'],...$values]) : 0];
    }

    private function employees(): array
    {
        $role=$this->choice('role',['assigned','leader','manager','member'],'assigned');
        $counts=[];
        foreach (['pending','due_today','due_in_7_days','overdue','long_due','with_issues','completed'] as $tile) {
            $counts[$tile]=$this->grouped($tile,$role);
        }
        return array_map(fn($person)=>$person+['task_role'=>$role]+array_map(fn($value)=>$value[$person['user_id']] ?? 0,$counts),$this->users(!$this->admin));
    }

    private function users(bool $mine=false): array
    {
        return $this->rows('SELECT id AS user_id,full_name AS name,email,designation,system_role AS role
            FROM accounts_user WHERE firm_id=? AND is_active=1'.($mine ? ' AND id=?' : '').' ORDER BY full_name,id',
            [$this->firm['id'],...($mine ? [$this->actor['id']] : [])]);
    }

    private function grouped(string $tile,string $role): array
    {
        [$where,$bind]=$this->tile($tile);
        $by=$role==='member' ? 'm.user_id' : "t.{$role}_user_id";
        $join=$role==='member' ? ' JOIN tasks_taskmember m ON m.task_id=t.id AND m.removed_at IS NULL' : '';
        return array_column($this->rows("SELECT {$by} AS person,COUNT(*) AS amount FROM tasks_task t{$join}
            WHERE t.firm_id=? AND t.status<>'deleted' AND {$by} IS NOT NULL AND {$where} GROUP BY {$by}",[$this->firm['id'],...$bind]),'amount','person');
    }

    private function grid(): array
    {
        $role=$this->choice('role',['assigned','leader','manager'],'assigned');
        $tile=$this->choice('tile',self::TILES,'pending');
        [$where,$bind]=$this->tile($tile);
        $field="t.{$role}_user_id";
        $rows=$this->rows("SELECT s.id,CONCAT(c.name,' → ',s.name) AS name,{$field} AS person,COUNT(*) AS amount
            FROM tasks_task t JOIN services_tasktype k ON k.id=t.task_type_id
            JOIN services_service s ON s.id=k.service_id JOIN services_servicecategory c ON c.id=s.category_id
            WHERE t.firm_id=? AND t.status<>'deleted' AND {$field} IS NOT NULL AND {$where}
            GROUP BY s.id,c.name,s.name,{$field} ORDER BY name,s.id",[$this->firm['id'],...$bind]);
        $services=$grid=[];
        foreach ($rows as $row) {
            $services[$row['id']]=['id'=>$row['id'],'name'=>$row['name']];
            $grid[$row['id']][$row['person']]=$row['amount'];
        }
        return ['role'=>$role,'tile'=>$tile,'grid'=>(object)$grid,'services'=>array_values($services),
            'users'=>array_map(static fn($row)=>['id'=>$row['user_id'],'name'=>$row['name']],$this->users())];
    }

    private function clients(bool $export): array
    {
        $from='FROM clients_client c WHERE c.firm_id=? AND c.is_active=1';
        $bind=[$this->firm['id']];
        if ($group=$this->value('client_group')) { $from.=' AND c.client_group_id=?'; $bind[]=$group; }
        if ($search=$this->value('search')) { $from.=' AND LOWER(c.name) LIKE ?'; $bind[]='%'.mb_strtolower($search).'%'; }
        $tasks="SELECT COUNT(*) FROM tasks_task t WHERE t.firm_id=c.firm_id AND t.client_id=c.id AND t.status<>'deleted'";
        return $this->page("SELECT c.id AS client_id,c.name AS client_name,c.pan_masked,c.gstin,({$tasks}) AS total_tasks,
            ({$tasks} AND t.status IN ('not_started','in_process','on_hold')) AS pending,({$tasks} AND t.status='completed') AS completed,
            ({$tasks} AND t.status='completed' AND t.billing_state='unbilled') AS unbilled ",$from,$bind,'c.name,c.id',$export);
    }

    private function types(): array
    {
        $tasks="SELECT COUNT(*) FROM tasks_task t WHERE t.firm_id=c.firm_id AND t.task_type_id=k.id AND t.status<>'deleted'";
        return $this->rows("SELECT k.id AS task_type_id,k.name,s.name AS service,k.code,({$tasks}) AS total,
            ({$tasks} AND t.status='not_started') AS not_started,({$tasks} AND t.status='in_process') AS in_process,
            ({$tasks} AND t.status='on_hold') AS on_hold,({$tasks} AND t.status='completed') AS completed
            FROM services_tasktype k JOIN services_service s ON s.id=k.service_id JOIN services_servicecategory c ON c.id=s.category_id
            WHERE c.firm_id=? AND k.is_active=1 ORDER BY k.name,k.id",[$this->firm['id']]);
    }

    private function timeLogs(bool $export): array
    {
        $user=$this->value('user_id');
        if (!$this->admin && $user!=='' && $user!==$this->actor['id']) {
            throw new RequestProblem(403,['error'=>'You can only see your own time logs.']);
        }
        $from='FROM tasks_tasktimelog x JOIN tasks_task t ON t.id=x.task_id JOIN clients_client c ON c.id=t.client_id
            JOIN accounts_user u ON u.id=x.user_id WHERE t.firm_id=?';
        $bind=[$this->firm['id']];
        if ($user || !$this->admin) { $from.=' AND x.user_id=?'; $bind[]=$user ?: $this->actor['id']; }
        [$from,$bind]=$this->dates($from,$bind,'x.work_date',false);
        $data=$this->page('SELECT x.id,u.full_name AS user_name,t.id AS task_id,t.task_number,t.title AS task_title,c.name AS client_name,
            x.work_date,x.minutes,x.is_billable,x.note,t.status AS task_status ',$from,$bind,'x.work_date DESC,x.created_at DESC,x.id',$export,
            static fn($row)=>array_replace($row,['is_billable'=>(bool)$row['is_billable'],'hours'=>round($row['minutes']/60,2)]));
        return $export ? $data : $data+['total_hours'=>round((float)Database::query($this->db,'SELECT SUM(x.minutes) '.$from,$bind)->fetchColumn()/60,1)];
    }

    private function activity(): array
    {
        $response=[];
        foreach (['created','completed','deleted'] as $action) {
            $column=$action.'_at';
            [$from,$bind]=$this->dates("FROM tasks_task t WHERE t.firm_id=? AND t.{$column} IS NOT NULL".($action==='deleted' ? " AND t.status='deleted'" : ''),
                [$this->firm['id']],'t.'.$column);
            $response[$action.'_count']=$this->count($from,$bind);
            $rows=$this->rows("SELECT t.task_number AS number,t.title,t.{$column} AS date ".($action==='deleted' ? ',t.delete_reason AS reason ' : '')
                .$from." ORDER BY t.{$column} DESC,t.id LIMIT 20",$bind);
            $response['recent_'.$action]=array_map(fn($row)=>$this->stamps($row,['date']),$rows);
        }
        return $response;
    }

    private function taskRows(bool $deleted): array
    {
        $base='SELECT t.id AS task_id,t.task_number,t.title,c.name AS client_name,';
        $from='FROM tasks_task t JOIN clients_client c ON c.id=t.client_id ';
        return $deleted
            ? $this->page($base."COALESCE(u.full_name,'Unknown') AS deleted_by,t.delete_reason,t.deleted_at ",
                $from."LEFT JOIN accounts_user u ON u.id=t.deleted_by_id WHERE t.firm_id=? AND t.status='deleted'",[$this->firm['id']],
                't.deleted_at DESC,t.id',false,fn($row)=>$this->stamps($row,['deleted_at']))
            : $this->page($base.'u.full_name AS inactive_staff_name,u.email AS inactive_staff_email,t.due_date,t.status ',
                $from."JOIN accounts_user u ON u.id=t.assigned_user_id WHERE t.firm_id=? AND u.is_active=0 AND t.status IN ('not_started','in_process','on_hold')",
                [$this->firm['id']],'t.due_date,t.id');
    }

    private function assignments(): array
    {
        [$from,$bind]=$this->dates('FROM tasks_taskassignmentlog x JOIN tasks_task t ON t.id=x.task_id
            LEFT JOIN accounts_user o ON o.id=x.old_user_id LEFT JOIN accounts_user n ON n.id=x.new_user_id
            LEFT JOIN accounts_user u ON u.id=x.changed_by_id WHERE t.firm_id=?',[$this->firm['id']],'x.changed_at');
        return $this->page("SELECT t.id AS task_id,t.task_number,x.field,COALESCE(o.full_name,'Unassigned') AS old_user,
            COALESCE(n.full_name,'Unassigned') AS new_user,COALESCE(u.full_name,'System') AS changed_by,x.reason,x.trigger,x.changed_at ",
            $from,$bind,'x.changed_at DESC,x.id',false,fn($row)=>$this->stamps($row,['changed_at']));
    }

    private function issues(bool $export): array
    {
        $base="FROM tasks_taskissue x JOIN tasks_task t ON t.id=x.task_id JOIN services_pendingissuelabel l ON l.id=x.label_id
            WHERE t.firm_id=? AND t.status<>'deleted'";
        $source="FROM tasks_taskissue x JOIN tasks_task t ON t.id=x.task_id JOIN clients_client c ON c.id=t.client_id
            JOIN services_pendingissuelabel l ON l.id=x.label_id LEFT JOIN accounts_user r ON r.id=x.raised_by_id
            LEFT JOIN accounts_user u ON u.id=x.resolved_by_id WHERE t.firm_id=? AND t.status<>'deleted'";
        $bind=[$this->firm['id']];
        $state=$this->value('status') ?: 'open';
        if (in_array($state,['open','resolved'],true)) { $source.=' AND x.status=?'; $bind[]=$state; }
        if ($label=$this->value('label')) { $source.=' AND l.name=?'; $bind[]=$label; }
        [$source,$bind]=$this->dates($source,$bind,'x.raised_at');
        $result=$this->page("SELECT x.id,t.id AS task_id,t.task_number,c.name AS client_name,l.name AS label,x.detail,x.status,
            COALESCE(r.full_name,'') AS raised_by,x.raised_at,x.due_date,COALESCE(u.full_name,'') AS resolved_by,x.resolved_at ",
            $source,$bind,'x.raised_at DESC,x.id',$export,fn($row)=>$this->stamps($row,['raised_at','resolved_at'])+
                ['is_overdue'=>$row['status']==='open' && $row['due_date']!==null && $row['due_date']<$this->today->format('Y-m-d')]);
        if ($export) return $result;
        $labels=$this->rows("SELECT l.name AS label__name,l.is_client_side AS label__is_client_side,COUNT(*) AS open {$base}
            AND x.status='open' GROUP BY l.id,l.name,l.is_client_side ORDER BY open DESC,l.name",[$this->firm['id']]);
        return $result+['by_label'=>array_map(static fn($row)=>array_replace($row,['label__is_client_side'=>(bool)$row['label__is_client_side']]),$labels),
            'raised_count'=>$this->count(...$this->dates($base,[$this->firm['id']],'x.raised_at')),
            'resolved_count'=>$this->count(...$this->dates($base." AND x.status='resolved'",[$this->firm['id']],'x.resolved_at')),
            'overdue_followups'=>$this->count($base." AND x.status='open' AND x.due_date<?",[$this->firm['id'],$this->today->format('Y-m-d')])];
    }

    private function performers(): array
    {
        $metric=$this->choice('metric',['completed','hours','issues_resolved','comments'],'completed');
        $metrics=[];
        foreach ([
            'completed'=>['FROM tasks_task t WHERE t.firm_id=? AND t.status=\'completed\'','t.completed_by_id','t.completed_at','COUNT(*)',true],
            'hours'=>['FROM tasks_tasktimelog x JOIN tasks_task t ON t.id=x.task_id WHERE t.firm_id=?','x.user_id','x.work_date','SUM(x.minutes)',false],
            'issues_resolved'=>["FROM tasks_taskissue x JOIN tasks_task t ON t.id=x.task_id WHERE t.firm_id=? AND x.status='resolved'",'x.resolved_by_id','x.resolved_at','COUNT(*)',true],
            'comments'=>['FROM tasks_taskcomment x JOIN tasks_task t ON t.id=x.task_id WHERE t.firm_id=?','x.user_id','x.created_at','COUNT(*)',true],
        ] as $key=>[$source,$person,$field,$aggregate,$timestamp]) {
            [$from,$bind]=$this->dates($source,[$this->firm['id']],$field,$timestamp);
            $metrics[$key]=array_column($this->rows("SELECT {$person} AS person,{$aggregate} AS amount {$from} GROUP BY {$person}",$bind),'amount','person');
        }
        $rows=[];
        foreach ($this->users() as $user) {
            $row=array_intersect_key($user,array_flip(['user_id','name','role']));
            foreach ($metrics as $key=>$amounts) {
                $amount=$amounts[$user['user_id']] ?? 0;
                $row[$key]=$key==='hours' ? round($amount/60,1) : (int)$amount;
            }
            $rows[]=$row;
        }
        $ranked=$rows;
        usort($ranked,static fn($a,$b)=>$b[$metric]<=>$a[$metric]);
        return ['metric'=>$metric,'rows'=>$rows,'top'=>array_slice($ranked,0,3),'bottom'=>count($ranked)>3 ? array_reverse(array_slice($ranked,-3)) : []];
    }

    private function audit(bool $export): array
    {
        $from='FROM common_auditlog x LEFT JOIN accounts_user u ON u.id=x.actor_user_id AND u.firm_id=x.firm_id WHERE x.firm_id=?';
        $bind=[$this->firm['id']];
        foreach (['entity_type','entity_id','action','actor'] as $field) {
            $value=$this->value($field);
            if ($value==='') continue;
            if ($field==='actor' && $value==='system') { $from.=' AND x.actor_user_id IS NULL'; continue; }
            $from.=match($field) { 'actor'=>' AND x.actor_user_id=?', 'action'=>' AND LOWER(x.action) LIKE ?', default=>' AND x.'.$field.'=?' };
            $bind[]=match($field) { 'actor'=>TaskInput::id(['actor'=>$value],'actor'), 'action'=>'%'.mb_strtolower($value).'%', default=>$value };
        }
        [$from,$bind]=$this->dates($from,$bind,'x.created_at');
        $result=$this->page("SELECT x.id,x.action,x.entity_type,x.entity_id,x.old_value,x.new_value,x.ip,x.created_at,
            COALESCE(u.full_name,IF(x.actor_type='system','System','?')) AS actor ",$from,$bind,'x.created_at DESC,x.id',$export,function($row) {
                foreach (['old_value','new_value'] as $key) if ($row[$key]!==null) $row[$key]=json_decode($row[$key],true,flags:JSON_THROW_ON_ERROR);
                return $this->stamps($row,['created_at']);
            });
        if ($export) return $result;
        $actors=$this->rows("SELECT DISTINCT x.actor_user_id AS id,COALESCE(u.full_name,'?') AS name FROM common_auditlog x
            LEFT JOIN accounts_user u ON u.id=x.actor_user_id AND u.firm_id=x.firm_id WHERE x.firm_id=? AND x.actor_user_id IS NOT NULL ORDER BY LOWER(name)",
            [$this->firm['id']]);
        if ($this->count('FROM common_auditlog WHERE firm_id=? AND actor_user_id IS NULL',[$this->firm['id']])) $actors[]=['id'=>'system','name'=>'System'];
        $actions=array_column($this->rows('SELECT DISTINCT action FROM common_auditlog WHERE firm_id=? ORDER BY action LIMIT 200',[$this->firm['id']]),'action');
        return $result+compact('actors','actions');
    }

    private function page(string $select,string $from,array $bind,string $order,bool $export=false,?callable $format=null): array
    {
        $rows=fn($limit)=>$this->rows($select.$from.' ORDER BY '.$order.$limit,$bind);
        $map=static fn($result)=>$format ? array_map($format,$result) : $result;
        if ($export) return ['results'=>$map($rows(' LIMIT 10000'))];
        $page=filter_var($this->input['page'] ?? 1,FILTER_VALIDATE_INT);
        $size=filter_var($this->input['page_size'] ?? 50,FILTER_VALIDATE_INT);
        if ($page===false || $size===false) throw new InvalidFields(['page'=>'page and page_size must be numbers.']);
        $page=max(1,$page);
        $size=min(500,max(1,$size));
        $count=$this->count($from,$bind);
        $max=max(1,(int)ceil($count/$size));
        return ['count'=>$count,'page'=>$page,'total_pages'=>$max,'results'=>$page>$max ? [] : $map($rows(' LIMIT '.$size.' OFFSET '.(($page-1)*$size)))];
    }

    private function dates(string $from,array $bind,string $column,bool $timestamp=true): array
    {
        foreach (['start_date'=>'>=','end_date'=>$timestamp ? '<' : '<='] as $key=>$operator) {
            $value=TaskInput::date($this->input,$key,false);
            if ($value===null) continue;
            $from.=' AND '.$column.$operator.'?';
            if ($timestamp) {
                $date=new DateTimeImmutable($value,new DateTimeZone($this->firm['timezone']));
                if ($key==='end_date') $date=$date->modify('+1 day');
                $value=$date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }
            $bind[]=$value;
        }
        return [$from,$bind];
    }

    private function choice(string $field,array $options,string $default): string
    {
        $choice=$this->value($field) ?: $default;
        if (!in_array($choice,$options,true)) throw new InvalidFields([$field=>'Choose one of: '.implode(', ',$options).'.']);
        return $choice;
    }

    private function value(string $key): string
    {
        return is_string($this->input[$key] ?? null) ? trim($this->input[$key]) : '';
    }

    private function tile(string $tile): array
    {
        return TaskRead::condition($tile,$this->firm,$this->today);
    }

    private function stamps(array $row,array $keys): array
    {
        foreach ($keys as $key) if (isset($row[$key])) $row[$key]=Auth::iso($row[$key]);
        return $row;
    }

    /** Fees billed per service line from issued invoices (lines keep the task's service; free-text lines fall under "Other"). */
    private function billingServices(): array
    {
        [$from,$bind]=$this->dates("FROM billing_invoice_lines l JOIN billing_invoices i ON i.id=l.invoice_id AND i.firm_id=l.firm_id
            LEFT JOIN services_service s ON s.id=l.service_id WHERE l.firm_id=? AND i.status='issued'",[$this->firm['id']],'i.invoice_date',false);
        return $this->rows("SELECT COALESCE(s.name,'Other / reimbursements') AS service,COUNT(DISTINCT i.id) AS invoices,COUNT(*) AS lines_billed,
            COUNT(DISTINCT i.client_id) AS clients,SUM(CASE WHEN l.is_taxable=1 THEN l.amount ELSE 0 END) AS fees,
            SUM(CASE WHEN l.is_taxable=0 THEN l.amount ELSE 0 END) AS reimbursements,SUM(l.amount) AS total
            {$from} GROUP BY s.id,s.name ORDER BY total DESC,service",$bind);
    }

    private function rows(string $sql,array $bind): array
    {
        return Database::query($this->db,$sql,$bind)->fetchAll();
    }

    private function count(string $sql,array $bind): int
    {
        return (int)Database::query($this->db,'SELECT COUNT(*) '.$sql,$bind)->fetchColumn();
    }
}
