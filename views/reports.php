<?php
$queryValue=static fn(string $field): string=>is_string($_GET[$field] ?? null) ? $_GET[$field] : '';
$reportUrl=static fn(array $params): string=>$http->url('/reports?'.http_build_query($params));
// Indian digit grouping (en-IN): 12,34,567.5
$indian=static function (mixed $value): string {
    if (!is_numeric($value)) return (string) $value;
    $number=(float) $value;
    $text=rtrim(rtrim(number_format(abs($number),2,'.',''),'0'),'.');
    [$whole,$fraction]=array_pad(explode('.',$text,2),2,null);
    if (strlen($whole)>3) {
        $whole=preg_replace('/\B(?=(\d{2})+(?!\d))/',',',substr($whole,0,-3)).','.substr($whole,-3);
    }
    return ($number<0 ? '-' : '').$whole.($fraction!==null ? '.'.$fraction : '');
};
$numeric=match ($name) {
    'employees'=>['pending','due_today','due_in_7_days','overdue','long_due','with_issues','completed'],
    'clients'=>['total_tasks','pending','completed','unbilled'],
    'task-types'=>['total','not_started','in_process','on_hold','completed'],
    'performers'=>['completed','hours','issues_resolved','comments'],
    'timelogs'=>['hours'],
    'billing-services'=>['clients','invoices','lines_billed','fees','reimbursements','total'],
    'service-staff'=>array_values(array_diff(array_keys($columns),['service'])),
    default=>[],
};
$filtered=in_array($name,['timelogs','issues','performers','activity','assignment-changes','audit-log','clients','service-staff','employees','billing-services'],true);
// Rupee columns keep two decimals (₹1,23,456.00); other numbers drop trailing zeros.
$money=$name==='billing-services' ? ['fees','reimbursements','total'] : [];
$rupees=static function (mixed $value) use ($indian): string {
    $text=$indian(round((float)$value,2));
    $dot=strpos($text,'.');
    return $dot===false ? $text.'.00' : str_pad($text,$dot+3,'0');
};
$csvUrl=$http->url('/api/v1/reports/'.$name.'?'.http_build_query(['export'=>'csv']+array_diff_key($_GET,array_flip(['report','page','export']))));
?>
<div class="report-page">
<div class="page-heading workbench-heading">
    <div>
        <h1>Reports &amp; Analytics</h1>
        <p class="muted">Every number comes from the same server rules as the dashboard. Use CSV to open a report in Excel.</p>
    </div>
</div>
<nav class="report-shortcuts" aria-label="Task list shortcuts">
    <?php foreach (['long_due'=>'Long due','unbilled'=>'Unbilled completed','completed_fy'=>'Completed this FY',
        'waiting_on_client'=>'Waiting on client','overdue'=>'Overdue','due_in_7_days'=>'Due in 7 days'] as $tile=>$caption): ?>
        <a class="btn btn-sm" href="<?= e(taskListUrl($http,['tile'=>$tile])) ?>"><?= e($caption) ?> <?php icon('ExternalLink'); ?></a>
    <?php endforeach; ?>
</nav>
<div class="report-layout">
    <nav class="report-menu" aria-label="Reports">
        <a class="report-menu-overview" href="<?= e($http->url('/reports')) ?>"><?php icon('BarChart3'); ?> Task overview</a>
        <?php foreach ($labels as $key=>$label): ?>
            <a href="<?= e($reportUrl(['report'=>$key])) ?>"<?= $key===$name ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <section class="report-card" aria-labelledby="report-title">
        <div class="report-card-head">
            <h2 id="report-title"><?= e($labels[$name]) ?></h2>
        </div>
        <form class="report-filters" method="get" action="<?= e($http->url('/reports')) ?>" data-report-filters>
            <input type="hidden" name="report" value="<?= e($name) ?>">
            <?php
            if (in_array($name,['timelogs','issues','performers','activity','assignment-changes','audit-log','billing-services'],true)) {
                inputField('From','start_date',$queryValue('start_date'),['type'=>'date']);
                inputField('To','end_date',$queryValue('end_date'),['type'=>'date']);
            }
            if ($name==='clients') inputField('Client','search',$queryValue('search'),['type'=>'search','placeholder'=>'Name']);
            if (in_array($name,['employees','service-staff'],true)) {
                $roles=['assigned'=>'Assigned','leader'=>'Leader','manager'=>'Manager'];
                if ($name==='employees') $roles['member']='Member';
                selectField('Task role','role',$roles,$queryValue('role'));
            }
            if ($name==='service-staff') selectField('Count','tile',['pending'=>'Pending','overdue'=>'Overdue','due_in_7_days'=>'Due in 7 days','completed_fy'=>'Completed this FY'],$queryValue('tile'));
            if ($name==='issues') {
                echo '<input type="hidden" name="label" value="'.e($queryValue('label')).'">';
                selectField('Status','status',['open'=>'Open','resolved'=>'Resolved','all'=>'All'],$queryValue('status'));
            }
            if ($name==='audit-log') {
                selectField('Who','actor',[''=>'Everyone']+array_column($data['actors'],'name','id'),$queryValue('actor'));
                $actions=$data['actions'];
                sort($actions);
                selectField('Action','action',[''=>'All']+array_combine($actions,$actions),$queryValue('action'));
                inputField('Entity id','entity_id',$queryValue('entity_id'),['placeholder'=>'Task / client id']);
            }
            if ($name==='performers') selectField('Rank by','metric',['completed'=>'Tasks completed','hours'=>'Hours logged','issues_resolved'=>'Issues resolved','comments'=>'Comments'],$data['metric']);
            ?>
            <?php if ($filtered): ?><button type="submit" class="btn-sm btn-primary" data-report-run>Run report</button><?php endif; ?>
            <?php if ($exportable): ?>
                <a class="btn btn-sm report-csv" href="<?= e($csvUrl) ?>"><?php icon('Download'); ?> CSV</a>
            <?php endif; ?>
        </form>
        <?php if ($name==='timelogs' && isset($data['total_hours'])): ?>
            <p class="report-note">Total for the filters: <strong><?= e($indian($data['total_hours'])) ?> h</strong></p>
        <?php endif; ?>
        <?php if ($name==='issues'): ?>
            <div class="report-band">
                <p>In the dates: <strong><?= e($indian($data['raised_count'])) ?></strong> raised · <strong><?= e($indian($data['resolved_count'])) ?></strong> resolved ·
                    <strong class="text-overdue"><?= e($indian($data['overdue_followups'])) ?></strong> open with an overdue follow-up date.</p>
                <?php if ($data['by_label']): ?>
                    <nav class="report-label-filters" aria-label="Filter by issue label">
                        <?php $currentLabel=$queryValue('label'); ?>
                        <?php foreach ($data['by_label'] as $label): ?>
                            <a class="btn btn-sm"<?= $currentLabel===$label['label__name'] ? ' aria-current="true"' : '' ?>
                                href="<?= e($reportUrl(array_replace($_GET,['report'=>$name,'label'=>$label['label__name'],'page'=>1]))) ?>"><?= e($label['label__name']) ?><?= !empty($label['label__is_client_side']) ? ' (client)' : '' ?>: <strong><?= e($indian($label['open'])) ?></strong></a>
                        <?php endforeach; ?>
                        <?php if ($currentLabel!==''): ?>
                            <a class="btn btn-sm btn-ghost" href="<?= e($reportUrl(array_diff_key(array_replace($_GET,['report'=>$name]),['label'=>1,'page'=>1]))) ?>"><?php icon('X'); ?> All labels</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($name==='performers' && $data['top']): ?>
            <div class="report-rank">
                <?php foreach (['top'=>'Top','bottom'=>'Needs attention'] as $key=>$caption): if (!$data[$key]) continue; ?>
                    <section class="report-rank-card report-rank-<?= e($key) ?>"><h3><?= e($caption) ?></h3>
                        <?php foreach ($data[$key] as $entry): ?><p><?= e($entry['name']) ?>: <strong><?= e($indian($entry[$data['metric']])) ?></strong></p><?php endforeach; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($name==='activity'): ?>
            <div class="report-activity">
                <div class="report-counts">
                    <?php foreach (['created','completed','deleted'] as $action): ?>
                        <div><strong><?= e($indian($data[$action.'_count'])) ?></strong><span><?= e(ucfirst($action)) ?></span></div>
                    <?php endforeach; ?>
                </div>
                <?php foreach (['created','completed','deleted'] as $action): ?>
                    <h3>Latest <?= e($action) ?></h3>
                    <ul class="report-recent">
                        <?php if (!$data['recent_'.$action]): ?><li class="muted">None</li><?php endif; ?>
                        <?php foreach ($data['recent_'.$action] as $item): ?>
                            <li><span class="report-mono"><?= e($item['number']) ?></span> · <?= e($item['title'].' · '.firmDate($item['date'],$firm,true)) ?>
                                <?php if (!empty($item['reason'])): ?> — <?= e($item['reason']) ?><?php endif; ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="table-scroll report-table"><table>
                <thead><tr><?php foreach ($columns as $key=>$caption): ?><th scope="col"<?= in_array($key,$numeric,true) ? ' class="num"' : '' ?>><?= e($caption) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                    <?php if (!$rows): ?>
                        <tr><td colspan="<?= e(max(1,count($columns))) ?>" class="report-empty"><?= $name==='service-staff' ? 'No tasks.' : 'No rows for these filters.' ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $row): ?><tr>
                        <?php foreach ($columns as $key=>$caption): $value=$row[$key] ?? null; $isNumber=in_array($key,$numeric,true); ?>
                            <?php if ($isNumber): ?>
                                <?php $amount=$value ?? 0; ?>
                                <td class="num<?= $name==='service-staff' ? ($key==='total' ? ' report-total' : (!$amount ? ' report-zero' : ' report-hit')) : '' ?>"><?= e(in_array($key,$money,true) ? $rupees($amount) : $indian($amount)) ?></td>
                                <?php continue; ?>
                            <?php endif; ?>
                            <td>
                                <?php if ($key==='task_number' && !empty($row['task_id'])): ?>
                                    <a class="report-mono" href="<?= e($http->url('/tasks/'.$row['task_id'])) ?>"><?= e($value) ?></a>
                                <?php elseif ($key==='details' || is_array($value)): ?>
                                    <?php $decoded=$key==='details' ? array_intersect_key($row,array_flip(['entity_id','old_value','new_value','ip'])) : $value; ?>
                                    <details><summary>Values</summary><pre><?= e(json_encode($decoded,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)) ?></pre></details>
                                <?php elseif ($key==='due_date' && $name==='issues' && $value): ?>
                                    <span<?= !empty($row['is_overdue']) ? ' class="text-overdue"' : '' ?>><?= e(firmDate($value,$firm)) ?></span>
                                <?php elseif ($value && in_array($key,['created_at','changed_at','raised_at','deleted_at','due_date','work_date'],true)): ?>
                                    <?= e(firmDate($value,$firm,str_ends_with($key,'_at'))) ?>
                                <?php elseif ($key==='task_status' && $value==='completed'): ?><span class="report-warn">completed</span>
                                <?php elseif (in_array($key,['pan_masked','gstin'],true) && $value): ?><span class="report-mono"><?= e($value) ?></span>
                                <?php elseif (is_bool($value)): ?><?= $value ? 'Yes' : 'No' ?>
                                <?php else: ?><?= e($value===null || $value==='' ? '—' : (string)$value) ?><?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr><?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
        <?php if (($data['total_pages'] ?? 0)>1): ?>
            <nav class="pagination" aria-label="Report pages">
                <span><?= isset($data['count']) ? e($indian($data['count'])).' rows' : '' ?></span>
                <span class="report-pager">
                    <?php if ($data['page']>1): ?><a href="<?= e($reportUrl(array_replace($_GET,['page'=>$data['page']-1]))) ?>">Previous</a><?php endif; ?>
                    <span>Page <?= e($data['page']) ?> of <?= e($data['total_pages']) ?></span>
                    <?php if ($data['page']<$data['total_pages']): ?><a href="<?= e($reportUrl(array_replace($_GET,['page'=>$data['page']+1]))) ?>">Next</a><?php endif; ?>
                </span>
            </nav>
        <?php endif; ?>
    </section>
</div>
</div>
