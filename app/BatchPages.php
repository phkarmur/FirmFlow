<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class BatchPages
{
    public function __construct(private readonly PDO $db) {}

    public function api(string $path,string $method,array $actor,?array $firm,array $input,Http $http): never
    {
        if (!$firm || !Auth::isAdmin($actor)) Http::json(['detail'=>'You do not have permission to perform this action.'],403);
        $batches=new Batches($this->db,$firm);
        try {
            if ($path==='/api/v1/bulk' && $method==='GET') {
                Http::json(['batches'=>rtrim($http->config['app_url'],'/').$http->url('/api/v1/bulk/batches/')]);
            }
            if (!preg_match('~\A/api/v1/bulk/batches(?:/([a-f0-9-]{36})(?:/(preview|commit|run_detail))?)?\z~',$path,$match)) {
                throw new RequestProblem(404,['detail'=>'Not found.']);
            }
            $id=$match[1] ?? null;
            if (!isset($match[2])) {
                switch ($method) {
                    case 'GET':
                        Http::json($id ? $batches->resource($batches->find($id)) : $batches->page($http,$path));
                    case 'POST':
                    case 'PUT':
                    case 'PATCH':
                        if (($method==='POST') !== ($id===null)) break;
                        Http::json($batches->save($actor,$id,$method,$input),$id===null ? 201 : 200);
                    case 'DELETE':
                        if (!$id) break;
                        $batches->delete($id);
                        http_response_code(204);
                        exit;
                }
            } else {
                $batch=$batches->find($id);
                $runs=new BatchRuns($this->db,$firm,$batches);
                if ($match[2]==='preview' && $method==='POST') {
                    Http::json($runs->preview($actor,$batch,is_string($input['period_id'] ?? null) ? $input['period_id'] : ''),201);
                }
                if ($match[2]==='commit' && $method==='POST') {
                    Http::json($runs->commit($actor,$batch,is_string($input['run_id'] ?? null) ? $input['run_id'] : ''));
                }
                if ($match[2]==='run_detail' && $method==='GET') {
                    $run=$batches->run($id,is_string($_GET['run_id'] ?? null) ? $_GET['run_id'] : '');
                    Http::json($run ?? ['error'=>'Run not found.'],$run ? 200 : 404);
                }
            }
            Http::json(['detail'=>'Method not allowed.'],405);
        } catch (RequestProblem $error) {
            Http::json($error->body,$error->status);
        } catch (InvalidFields $error) {
            Http::json(array_map(static fn ($value)=>(array)$value,$error->errors),400);
        }
    }

    public function render(string $path,array $actor,?array $firm,Http $http): never
    {
        if (!$firm || !Auth::isAdmin($actor)) Http::fail(403,'You do not have permission to perform this action.');
        $batches=new Batches($this->db,$firm);
        $viewDir=dirname(__DIR__).'/views';
        $fragment=filter_var($_GET['fragment'] ?? false,FILTER_VALIDATE_BOOLEAN);
        $groups=array_column(Database::query($this->db,'SELECT id,name FROM clients_clientgroup WHERE firm_id=? ORDER BY name',[$firm['id']])->fetchAll(),'name','id');
        $groupCounts=array_map('intval',array_column(Database::query($this->db,'SELECT g.id,COUNT(c.id) AS clients FROM clients_clientgroup g
            LEFT JOIN clients_client c ON c.client_group_id=g.id AND c.is_active=1 WHERE g.firm_id=? GROUP BY g.id',[$firm['id']])->fetchAll(),'clients','id'));
        $staff=array_column(Database::query($this->db,'SELECT id,full_name FROM accounts_user WHERE firm_id=? AND is_active=1 ORDER BY full_name',[$firm['id']])->fetchAll(),'full_name','id');
        $types=Database::query($this->db,'SELECT t.id,t.name,s.name AS service FROM services_tasktype t JOIN services_service s ON s.id=t.service_id
            JOIN services_servicecategory c ON c.id=s.category_id WHERE c.firm_id=? AND t.is_active=1 ORDER BY t.name',[$firm['id']])->fetchAll();
        try {
            if ($path==='/batches') {
                $title='Bulk and recurring batches';
                $listing=$batches->page($http,$path);
                $view='batches';
            } elseif ($path==='/batches/new') {
                $title='New batch';
                $batch=null;
                $view='batch-editor';
            } elseif (preg_match('~\A/batches/([a-f0-9-]{36})(?:/runs/([a-f0-9-]{36}))?\z~',$path,$match)) {
                $batch=$batches->resource($batches->find($match[1]));
                $title=$batch['name'];
                if (isset($match[2])) {
                    $run=$batches->run($batch['id'],$match[2]);
                    if (!$run) Http::fail(404,'Not found.');
                    $title=$batch['name'].' · '.$run['period_label'];
                    $view='batch-run-details';
                } else {
                    $action=$_GET['action'] ?? null;
                    $kind=$batch['period_kind'];
                    $periods=Database::query($this->db,'SELECT p.id,p.label FROM periods_period p
                        JOIN periods_financialyear y ON y.id=p.fy_id WHERE y.firm_id=? AND p.kind=? ORDER BY p.start_date DESC LIMIT 40',
                        [$firm['id'],$kind==='none' ? 'year' : $kind])->fetchAll();
                    $today=(new DateTimeImmutable('today',new DateTimeZone($firm['timezone'])))->format('Y-m-d');
                    $suggested=$kind==='none' ? null : (new Periods($this->db))->findPeriod($firm['id'],$kind,$today,$batch['schedule']->period_offset ?? -1);
                    $periodOptions=[''=>'Select period']+array_column($periods,'label','id');
                    if ($suggested) $periodOptions[$suggested['id']]=$suggested['label'];
                    $runs=$batches->runs($batch['id'],25);
                    $view=match(true) {
                        $fragment && $action==='edit'=>'batch-editor',
                        $fragment && $action==='run'=>'batch-preview',
                        default=>'batch-show',
                    };
                    if ($view==='batch-preview' && !$batch['is_active']) Http::fail(404,'Not found.');
                }
            } else {
                Http::fail(404,'Not found.');
            }
            if ($fragment) {
                require $viewDir.'/'.$view.'.php';
                exit;
            }
            if (in_array($view,['batch-editor','batch-run-details'],true)) {
                $partial=$view;
                $view='batch-page';
            }
            require $viewDir.'/workspace.php';
            exit;
        } catch (RequestProblem $error) {
            Http::fail($error->status,$error->getMessage());
        }
    }
}
