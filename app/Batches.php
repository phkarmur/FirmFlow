<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class Batches
{
    private const SOURCE = 'FROM bulk_bulkbatch b JOIN services_tasktype t ON t.id=b.task_type_id WHERE b.firm_id=?';
    private const SELECT = 'SELECT b.*,t.name AS task_type_name,t.period_kind ';

    public function __construct(private readonly PDO $db, private readonly array $firm) {}

    public function page(Http $http, string $path): array
    {
        $count = (int) Database::query($this->db, 'SELECT COUNT(*) '.self::SOURCE, [$this->firm['id']])->fetchColumn();
        $page = Page::for($count,$http,$path);
        $rows = Database::query($this->db, self::SELECT.self::SOURCE.' ORDER BY b.name,b.id'.$page->limit(), [$this->firm['id']])->fetchAll();

        return $page->result(array_map($this->resource(...), $rows));
    }

    public function find(string $id): array
    {
        return Database::query($this->db, self::SELECT.self::SOURCE.' AND b.id=?', [$this->firm['id'],$id])->fetch()
            ?: throw new RequestProblem(404, ['detail'=>'Not found.']);
    }

    public function resource(array $row): array
    {
        $schedule = json_decode($row['schedule'], true, flags: JSON_THROW_ON_ERROR);
        $result = array_intersect_key($row, array_flip(['id','name','client_selection','task_type_name','period_kind']));
        foreach (['default_assigned_user','default_leader_user','default_manager_user'] as $field) {
            $result[$field] = $row[$field.'_id'];
        }
        return $result + ['is_active'=>(bool) $row['is_active'],'task_type'=>$row['task_type_id'],'schedule'=>(object) $schedule,
            'last_runs'=>$this->runs($row['id'], 5, true),'next_run_date'=>$this->next($row,$schedule),'created_at'=>Auth::iso($row['created_at'])];
    }

    private function next(array $row, array $schedule): ?string
    {
        $day = $schedule['day_of_month'] ?? 0;
        if (!$row['is_active'] || $day < 1) {
            return null;
        }
        $today = new DateTimeImmutable('today',new DateTimeZone($this->firm['timezone']));
        $months = $schedule['months'] ?? [];
        $month = $today->modify('first day of this month');
        for ($i=0; $i<=12; $i++,$month=$month->modify('+1 month')) {
            $candidate=$month->modify('+'.($day-1).' days');
            if ($candidate >= $today && (!$months || in_array((int) $month->format('n'),$months,true))) {
                return $candidate->format('Y-m-d');
            }
        }

        return null;
    }

    public function save(array $actor, ?string $id, string $method, array $input): array
    {
        $this->db->beginTransaction();
        try {
            Database::query($this->db,'SELECT id FROM accounts_firm WHERE id=? FOR UPDATE',[$this->firm['id']]);
            if ($id !== null) $this->find($id);
            $values = [];
            if ($method !== 'PATCH' || array_key_exists('name',$input)) {
                $values['name'] = TaskInput::text($input,'name',150,1);
            }
            if ($method !== 'PATCH' || array_key_exists('task_type',$input)) {
                $type = (new ServiceCatalog($this->db,$this->firm))->row(CatalogSection::TaskTypes,TaskInput::id($input,'task_type'));
                if (!$type || !$type['is_active']) {
                    throw new InvalidFields(['task_type'=>'Task type is inactive or does not belong to this firm.']);
                }
                $values['task_type_id']=$type['id'];
            }
            foreach (['default_assigned_user','default_leader_user','default_manager_user'] as $field) {
                if (array_key_exists($field,$input)) {
                    $user=TaskInput::id($input,$field,false);
                    if ($user && !Database::query($this->db,'SELECT id FROM accounts_user WHERE firm_id=? AND id=? AND is_active=1',[$this->firm['id'],$user])->fetchColumn()) {
                        throw new InvalidFields([$field=>'User is inactive or not found in this firm.']);
                    }
                    $values[$field.'_id']=$user;
                }
            }
            if (array_key_exists('client_selection',$input)) {
                $values['client_selection']=$this->selection(TaskInput::text($input,'client_selection',255) ?: 'all');
            }
            if (array_key_exists('is_active',$input)) {
                $values['is_active']=(int) TaskInput::boolean($input,'is_active');
            }
            if (array_key_exists('schedule',$input)) {
                $values['schedule']=json_encode($this->schedule($input['schedule'] ?? []),JSON_THROW_ON_ERROR);
            }
            if ($id === null) {
                $branch=Database::query($this->db,'SELECT id FROM accounts_branch WHERE firm_id=? ORDER BY is_default DESC,id LIMIT 1',[$this->firm['id']])->fetchColumn();
                if (!$branch) {
                    throw new InvalidFields(['branch'=>'Configure a branch before creating batches.']);
                }
                $id=(new TaskEvents($this->db))->insert('bulk_bulkbatch',$values + ['firm_id'=>$this->firm['id'],'created_by_id'=>$actor['id'],
                    'branch_id'=>$branch,'schedule'=>'{}']);
            } elseif ($values) {
                $set=implode(', ',array_map(static fn ($field)=>'`'.$field.'`=?',array_keys($values)));
                Database::query($this->db,"UPDATE bulk_bulkbatch SET {$set},updated_at=UTC_TIMESTAMP(6) WHERE id=? AND firm_id=?",[...array_values($values),$id,$this->firm['id']]);
            }
            $result=$this->resource($this->find($id));
            $this->db->commit();
            return $result;
        } finally {
            if ($this->db->inTransaction()) $this->db->rollBack();
        }
    }

    public function delete(string $id): void
    {
        $count=Database::query($this->db,'DELETE FROM bulk_bulkbatch WHERE id=? AND firm_id=?',[$id,$this->firm['id']])->rowCount();
        if (!$count) throw new RequestProblem(404,['detail'=>'Not found.']);
    }

    private function selection(string $value): string
    {
        if ($value==='all') return $value;
        if (str_starts_with($value,'group:')) {
            $id=TaskInput::id(['client_selection'=>substr($value,6)],'client_selection');
            if (!Database::query($this->db,'SELECT id FROM clients_clientgroup WHERE firm_id=? AND id=?',[$this->firm['id'],$id])->fetchColumn()) {
                throw new InvalidFields(['client_selection'=>'Client group not found.']);
            }
            return 'group:'.$id;
        }
        if (!str_starts_with($value,'list:')) {
            throw new InvalidFields(['client_selection'=>'Use "all", "group:<id>" or "list:[id,id]".']);
        }
        $ids = $this->ids($value);
        if (!$ids) throw new InvalidFields(['client_selection'=>'Choose at least one client.']);
        foreach ($ids as $id) {
            TaskInput::id(['client_selection'=>$id],'client_selection');
        }
        $placeholders=implode(',',array_fill(0,count($ids),'?'));
        $count=Database::query($this->db,"SELECT COUNT(*) FROM clients_client WHERE firm_id=? AND id IN ({$placeholders})",[$this->firm['id'],...$ids])->fetchColumn();
        if ($count !== count($ids)) throw new InvalidFields(['client_selection'=>'Some chosen clients were not found.']);

        return 'list:['.implode(',',$ids).']';
    }

    public function ids(string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim',explode(',',trim(substr($value,5),'[] '))))));
    }

    private function schedule(mixed $schedule): array
    {
        if (!is_array($schedule)) throw new InvalidFields(['schedule'=>'Enter a valid schedule.']);
        $day=$schedule['day_of_month'] ?? null;
        $months=$schedule['months'] ?? [];
        $offset=$schedule['period_offset'] ?? -1;
        if ($day!==null && (!(is_int($day) || is_string($day)) || ($day=filter_var($day,FILTER_VALIDATE_INT))===false || $day<1 || $day>28)) {
            throw new InvalidFields(['schedule'=>'day_of_month must be 1-28 so it runs every month.']);
        }
        if (!is_array($months) || !array_is_list($months) || !array_all($months,static fn ($month)=>(is_string($month)||is_int($month)) && ctype_digit((string)$month) && $month>=1 && $month<=12)) {
            throw new InvalidFields(['schedule'=>'months must be numbers 1-12.']);
        }
        if (!in_array($offset,[-1,0,'-1','0'],true)) {
            throw new InvalidFields(['schedule'=>'period_offset must be -1 (previous period) or 0 (current period).']);
        }
        return ['day_of_month'=>$day,'months'=>array_map('intval',$months),'period_offset'=>(int)$offset];
    }

    public function runs(string $batch, int $limit, bool $committedOnly = false): array
    {
        $rows=Database::query($this->db,'SELECT r.*,p.label AS period_label,COALESCE(u.full_name,\'System\') AS run_by_name
            FROM bulk_bulkbatchrun r JOIN periods_period p ON p.id=r.period_id LEFT JOIN accounts_user u ON u.id=r.run_by_id
            WHERE r.batch_id=?'.($committedOnly ? " AND r.status<>'preview'" : '').' ORDER BY r.run_at DESC,r.id LIMIT '.$limit,[$batch])->fetchAll();
        return array_map(fn ($row)=>$this->runResource($row)+['run_by_name'=>$row['run_by_name']],$rows);
    }

    public function run(string $batch, string $id): ?array
    {
        $row=Database::query($this->db,'SELECT r.*,p.label AS period_label,b.name AS batch_name FROM bulk_bulkbatchrun r
            JOIN periods_period p ON p.id=r.period_id JOIN bulk_bulkbatch b ON b.id=r.batch_id
            WHERE r.batch_id=? AND r.id=? AND b.firm_id=?',[$batch,$id,$this->firm['id']])->fetch();
        if (!$row) return null;
        $items=Database::query($this->db,"SELECT i.id,i.outcome,i.message,i.client_id AS client,c.name AS client_name,i.task_id AS task,
            COALESCE(t.task_number,'') AS task_number FROM bulk_bulkbatchrunitem i JOIN clients_client c ON c.id=i.client_id
            LEFT JOIN tasks_task t ON t.id=i.task_id WHERE i.run_id=? ORDER BY c.name,i.id",[$id])->fetchAll();
        return $this->runResource($row)+['batch'=>$batch,'batch_name'=>$row['batch_name'],'fy'=>$row['fy_id'],'items'=>$items];
    }

    private function runResource(array $row): array
    {
        return array_intersect_key($row,array_flip(['id','status','created_count','skipped_count','error_count','period_label']))
            +['period'=>$row['period_id'],'run_at'=>Auth::iso($row['run_at'])];
    }
}
