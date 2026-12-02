<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class BatchRuns
{
    public function __construct(private readonly PDO $db, private readonly array $firm, private readonly Batches $batches) {}

    public function preview(array $actor,array $batch,string $periodId): array
    {
        $period=Database::query($this->db,'SELECT p.* FROM periods_period p JOIN periods_financialyear y ON p.fy_id=y.id
            WHERE p.id=? AND y.firm_id=?',[$periodId,$this->firm['id']])->fetch();
        if (!$period) throw new RequestProblem(400,['error'=>'Select a valid period.']);
        if ($batch['period_kind']!=='none' && $period['kind']!==$batch['period_kind']) {
            throw new RequestProblem(400,['error'=>"This task type needs a {$batch['period_kind']} period, not {$period['kind']}."]);
        }
        $this->db->beginTransaction();
        try {
            $events=new TaskEvents($this->db);
            $id=$events->insert('bulk_bulkbatchrun',['batch_id'=>$batch['id'],'fy_id'=>$period['fy_id'],'period_id'=>$period['id'],
                'run_by_id'=>$actor['id'],'run_at'=>gmdate('Y-m-d H:i:s'),'status'=>'preview']);
            $sql='SELECT id,is_active,is_blocked_for_new_tasks FROM clients_client WHERE firm_id=?';
            $bind=[$this->firm['id']];
            if (str_starts_with($batch['client_selection'],'group:')) {
                $sql.=' AND client_group_id=?';
                $bind[]=substr($batch['client_selection'],6);
            } elseif (str_starts_with($batch['client_selection'],'list:')) {
                $ids=$this->batches->ids($batch['client_selection']);
                $sql.=$ids ? ' AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')' : ' AND 1=0';
                array_push($bind,...$ids);
            }
            $existing=[];
            foreach (Database::query($this->db,"SELECT client_id,task_number FROM tasks_task WHERE firm_id=? AND task_type_id=?
                AND fy_id=? AND period_id=? AND status<>'deleted'",[$this->firm['id'],$batch['task_type_id'],$period['fy_id'],$period['id']])->fetchAll() as $row) {
                $existing[$row['client_id']]=$row['task_number'];
            }
            $planned=$skipped=0;
            foreach (Database::query($this->db,$sql.' ORDER BY name,id',$bind)->fetchAll() as $client) {
                [$outcome,$message]=match(true) {
                    !$client['is_active']=>['skipped_inactive','Client is deactivated'],
                    (bool)$client['is_blocked_for_new_tasks']=>['skipped_blocked','Client is blocked for new tasks'],
                    isset($existing[$client['id']])=>['skipped_duplicate','Task already exists: '.$existing[$client['id']]],
                    default=>['created','Will be created on commit'],
                };
                $events->insert('bulk_bulkbatchrunitem',['run_id'=>$id,'client_id'=>$client['id'],'outcome'=>$outcome,'message'=>$message]);
                $outcome==='created' ? $planned++ : $skipped++;
            }
            Database::query($this->db,'UPDATE bulk_bulkbatchrun SET created_count=?,skipped_count=? WHERE id=?',[$planned,$skipped,$id]);
            $result=$this->batches->run($batch['id'],$id);
            $this->db->commit();
            return $result;
        } finally {
            if ($this->db->inTransaction()) $this->db->rollBack();
        }
    }

    public function commit(array $actor,array $batch,string $id): array
    {
        $key='firmflow.run.'.$id;
        if ((int)Database::query($this->db,'SELECT GET_LOCK(?,0)',[$key])->fetchColumn()!==1) {
            throw new RequestProblem(409,['error'=>'This run is already being committed.']);
        }
        try {
            $run=$this->batches->run($batch['id'],$id);
            if (!$run) throw new RequestProblem(404,['error'=>'Preview run not found.']);
            if ($run['status']!=='preview') throw new RequestProblem(400,['error'=>'Can only commit a run in PREVIEW state.']);
            $creator=new TaskCreate($this->db);
            foreach ($run['items'] as $item) {
                if ($item['outcome']!=='created' || $item['task']) continue;
                $this->db->beginTransaction();
                try {
                    Database::query($this->db,'SELECT id FROM accounts_firm WHERE id=? FOR UPDATE',[$this->firm['id']]);
                    $row=Database::query($this->db,'SELECT outcome,task_id FROM bulk_bulkbatchrunitem WHERE run_id=? AND id=? FOR UPDATE',[$id,$item['id']])->fetch();
                    if (!$row || $row['task_id'] || $row['outcome']!=='created') {
                        $this->db->commit();
                        continue;
                    }
                    $existing=Database::query($this->db,"SELECT id,task_number FROM tasks_task WHERE firm_id=? AND task_type_id=?
                        AND fy_id=? AND period_id=? AND client_id=? AND status<>'deleted' LIMIT 1",
                        [$this->firm['id'],$batch['task_type_id'],$run['fy'],$run['period'],$item['client']])->fetch();
                    if ($existing) {
                        $outcome='skipped_duplicate';
                        $message='Task already exists: '.$existing['task_number'];
                        $taskId=$existing['id'];
                    } else {
                        $task=$creator->create($actor,$this->firm,['client'=>$item['client'],'task_type'=>$batch['task_type_id'],
                            'branch'=>$batch['branch_id'],'fy'=>$run['fy'],'period'=>$run['period'],
                            'assigned_user'=>$batch['default_assigned_user_id'],'leader_user'=>$batch['default_leader_user_id'],
                            'manager_user'=>$batch['default_manager_user_id']],$id);
                        $outcome='created';
                        $message='Created task: '.$task['task_number'];
                        $taskId=$task['id'];
                    }
                    Database::query($this->db,'UPDATE bulk_bulkbatchrunitem SET task_id=?,outcome=?,message=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?',
                        [$taskId,$outcome,$message,$item['id']]);
                    $this->db->commit();
                } catch (\Throwable $failure) {
                    if ($this->db->inTransaction()) $this->db->rollBack();
                    if ($failure instanceof InvalidFields) {
                        $message=(string)((array)array_values($failure->errors)[0])[0];
                    } else {
                        error_log('FirmFlow batch item failed: '.$failure::class);
                        $message='Could not create task. See server log.';
                    }
                    Database::query($this->db,"UPDATE bulk_bulkbatchrunitem SET outcome='error',message=? WHERE run_id=? AND id=? AND task_id IS NULL",
                        [mb_substr($message,0,255),$id,$item['id']]);
                }
            }
            $this->db->beginTransaction();
            $totals=Database::query($this->db,"SELECT COUNT(CASE WHEN outcome='created' AND task_id IS NOT NULL THEN 1 END) AS created_count,
                COUNT(CASE WHEN outcome IN ('skipped_duplicate','skipped_inactive','skipped_blocked') THEN 1 END) AS skipped_count,
                COUNT(CASE WHEN outcome='error' THEN 1 END) AS error_count FROM bulk_bulkbatchrunitem WHERE run_id=?",[$id])->fetch();
            Database::query($this->db,"UPDATE bulk_bulkbatchrun SET status='committed',run_at=UTC_TIMESTAMP(6),
                created_count=?,skipped_count=?,error_count=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?", [...array_values($totals),$id]);
            $this->notifyAdmins($batch, "Batch \"{$batch['name']}\" for {$run['period_label']} finished",
                "{$totals['created_count']} created, {$totals['skipped_count']} skipped, {$totals['error_count']} errors.", $actor['id']);
            $this->db->commit();
            return $this->batches->run($batch['id'],$id);
        } finally {
            if ($this->db->inTransaction()) $this->db->rollBack();
            Database::query($this->db,'SELECT RELEASE_LOCK(?)',[$key]);
        }
    }

    public function notifyAdmins(array $batch, string $title, string $body, ?string $actorId = null): void
    {
        $admins=Database::query($this->db,"SELECT u.id,p.in_app_enabled,p.email_enabled FROM accounts_user u
            LEFT JOIN notifications_notificationpreference p ON p.user_id=u.id WHERE u.firm_id=? AND u.is_active=1 AND u.system_role IN ('admin','superadmin')",
            [$this->firm['id']])->fetchAll();
        foreach ($admins as $admin) {
            if ($admin['id']===$actorId) continue;
            $channels=array_filter(['in_app'=>($admin['in_app_enabled'] ?? true) ? true : null,'email'=>($admin['email_enabled'] ?? true) ? 'pending' : null]);
            if (!$channels) continue;
            (new TaskEvents($this->db))->insert('notifications_notification',[
                'firm_id'=>$this->firm['id'],'user_id'=>$admin['id'],'kind'=>'bulk_run',
                'title'=>mb_substr($title,0,255), 'body'=>$body,
                'channels_sent'=>json_encode($channels,JSON_THROW_ON_ERROR),'link'=>'/tasks?tile=pending',
            ]);
        }
    }
}
