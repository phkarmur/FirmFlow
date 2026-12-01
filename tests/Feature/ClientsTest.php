<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientGroup;
use App\Models\Firm;
use App\Models\User;
use App\Services\AccountPasswords;
use App\Services\PanEncryption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

final class ClientsTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/v1/clients/';

    public function test_pan_is_encrypted_preserved_searchable_and_only_revealed_with_an_audit(): void
    {
        $firm = $this->signIn();
        $api = self::PATH;
        $pan = 'ABCDE1234F';
        $created = $this->postJson($api, [
            'name' => 'Aurora Devices', 'pan' => strtolower($pan), 'gstin' => '27ABCDE1234F1Z0',
        ])->assertCreated()->assertJsonPath('pan_masked', 'XXXXX1234X')
            ->assertJsonPath('state_code', '27')->assertJsonMissingPath('pan');
        $id = $created->json('id');
        $client = Client::findOrFail($id);
        $this->assertNotSame($pan, $client->pan_encrypted);
        $this->assertSame($pan, app(PanEncryption::class)->decrypt($client->pan_encrypted));
        $this->assertNotSame('', $client->pan_hash);

        $this->patchJson($api.$id.'/', ['pan' => '', 'notes' => 'Keep encrypted PAN'])
            ->assertOk()->assertJsonPath('pan_masked', 'XXXXX1234X');
        $this->assertSame($client->pan_encrypted, $client->fresh()->pan_encrypted);
        $this->getJson($api.'?search=abcde1234f')->assertOk()->assertJsonPath('count', 1);
        $this->postJson($api, ['name' => 'Duplicate', 'pan' => $pan])->assertBadRequest()->assertJsonStructure(['pan']);
        $this->postJson($api.$id.'/reveal_pan/', ['reason' => 'no'])->assertBadRequest();
        $this->postJson($api.$id.'/reveal_pan/', ['reason' => 'Check '.$pan])
            ->assertOk()->assertJsonPath('pan', $pan);
        $this->assertDatabaseHas('common_auditlog', [
            'firm_id' => $firm->id, 'entity_id' => $id, 'action' => 'client.pan_revealed',
        ]);
        $this->assertSame(['reason' => 'Check [redacted]'], AuditLog::where('action', 'client.pan_revealed')->firstOrFail()->new_value);

        $mismatch = '27AABCA1234F1Z9';
        $this->patchJson($api.$id.'/', ['gstin' => $mismatch])->assertBadRequest()
            ->assertJsonPath('gstin.0', 'GSTIN contains a PAN that does not match the client PAN.');
        $this->patchJson($api.$id.'/', ['remove_pan' => true])->assertOk()->assertJsonPath('pan_masked', '');
        $this->postJson($api.$id.'/reveal_pan/', ['reason' => 'Check record'])->assertNotFound();
    }

    public function test_contacts_groups_and_picker_are_scoped_to_the_active_firm(): void
    {
        $firm = $this->signIn();
        $other = Firm::create(['name' => 'Other Firm']);
        $otherGroup = ClientGroup::create(['firm_id' => $other->id, 'name' => 'Outside']);
        $outside = Client::create(['firm_id' => $other->id, 'name' => 'Outside Client']);
        $group = $this->postJson(self::PATH.'groups/', ['name' => 'Manufacturing'])->assertCreated()->json('id');

        $this->postJson(self::PATH, ['name' => 'Foreign Group', 'client_group' => $otherGroup->id])->assertBadRequest();
        $client = $this->postJson(self::PATH, ['name' => 'Local Client', 'client_group' => $group])
            ->assertCreated()->assertJsonPath('group_name', 'Manufacturing')->json('id');
        $this->postJson(self::PATH.'contacts/', ['client' => $outside->id, 'name' => 'Not ours'])->assertBadRequest();
        $contact = $this->postJson(self::PATH.'contacts/', ['client' => $client, 'name' => 'Main Contact', 'is_primary' => true])
            ->assertCreated()->json('id');
        $this->getJson(self::PATH.$client.'/')->assertOk()->assertJsonPath('contacts.0.id', $contact);
        $this->getJson(self::PATH.'groups/')->assertOk()->assertJsonPath('results.0.client_count', 1);
        $this->getJson(self::PATH.$outside->id.'/')->assertNotFound()->assertExactJson(['detail' => 'No Client matches the given query.']);
        $this->deleteJson(self::PATH.'groups/'.$group.'/')->assertNoContent();
        $this->getJson(self::PATH.$client.'/')->assertOk()->assertJsonPath('client_group', null);
        $this->postJson(self::PATH, ['name' => 'Dormant Client', 'is_active' => false])->assertCreated();

        $staff = $this->createUser($firm, 'staff@example.test', UserRole::Staff, true);
        $this->authenticate($staff);
        $this->getJson(self::PATH.'?picker=true')->assertOk()->assertJsonPath('count', 1)
            ->assertJsonPath('results.0.name', 'Local Client')->assertJsonMissingPath('results.0.email');
        $this->getJson(self::PATH)->assertOk()->assertJsonPath('count', 0);
        $this->getJson(self::PATH.$client.'/')->assertNotFound();
        $this->postJson(self::PATH.$client.'/reveal_pan/', ['reason' => 'attempt'])->assertForbidden();
    }

    public function test_csv_and_xlsx_imports_and_client_views(): void
    {
        $firm = $this->signIn();
        $this->withoutVite();
        $this->get('/clients')->assertOk()->assertSee('No matching clients found');
        $this->get('/clients/new')->assertOk()->assertSee('Create client');
        $this->get('/clients/new?fragment=1')->assertOk()->assertSee('Register Client')->assertDontSee('<html', false);
        $this->get('/clients?fragment=directory')->assertOk()->assertSee('No matching clients found')->assertDontSee('<html', false);

        $file = UploadedFile::fake()->createWithContent('clients.csv', "\xEF\xBB\xBFClient Name,PAN,Contact Person\r\nCSV Client,CABCA1234F,Chitra Pai\r\nWrong PAN,invalid,\r\n");
        $this->post(self::PATH.'import_spreadsheet/', ['file' => $file])->assertOk()
            ->assertJsonPath('imported_count', 1)->assertJsonPath('errors.0.row', 3);
        $contact = Client::where('firm_id', $firm->id)->where('name', 'CSV Client')->firstOrFail()->contacts()->firstOrFail();
        $this->assertSame('Chitra Pai', $contact->name);

        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray([['Client Name', 'Client Type'], ['Excel Client', 'company']]);
        $xlsx = UploadedFile::fake()->create('fixture.xlsx');
        (new Xlsx($sheet))->save($xlsx->getPathname());
        $this->post(self::PATH.'import_spreadsheet/', ['file' => $xlsx])->assertOk()->assertJsonPath('imported_count', 1);
        $download = $this->get(self::PATH.'download_template/')->assertOk()
            ->assertDownload('clients_import_template.csv');
        $this->assertStringContainsString('PAN,GSTIN', $download->streamedContent());

        $this->get('/clients?search=Excel')->assertOk()->assertSee('Excel Client')->assertDontSee('CSV Client');
        $this->get('/clients/'.$contact->client_id)->assertOk()->assertSee('Chitra Pai')->assertSee('XXXXX1234X')->assertDontSee('CABCA1234F');
        $this->get('/clients/'.$contact->client_id.'/edit')->assertOk()->assertSee('Remove PAN');
        $this->get('/clients/'.$contact->client_id.'?fragment=1')->assertOk()->assertSee('Contacts (1)')->assertDontSee('CABCA1234F');
        $this->get('/clients/'.$contact->client_id.'/reveal?fragment=1')->assertOk()->assertSee('GST Notice / Scrutiny Response')->assertDontSee('CABCA1234F');
        $this->deleteJson(self::PATH.$contact->client_id.'/')->assertNoContent();
        $this->assertDatabaseMissing('clients_clientcontact', ['id' => $contact->id]);
    }

    private function signIn(): Firm
    {
        config(['firmflow.pan_key' => 'ephemeral-client-test-key']);
        $firm = Firm::create(['name' => 'Test Firm']);
        $this->authenticate($this->createUser($firm, 'owner@example.test', UserRole::Superadmin));

        return $firm;
    }

    private function createUser(Firm $firm, string $email, UserRole $role, ?bool $canCreate = null): User
    {
        $user = $firm->users()->make(['email' => $email, 'full_name' => $role->value, 'system_role' => $role, 'can_create_tasks' => $canCreate]);
        $user->forceFill(['password' => app(AccountPasswords::class)->make('Stone!Sparrow70Sky')])->save();

        return $user->fresh();
    }

    private function authenticate(User $user): void
    {
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login/', ['email' => $user->email, 'password' => 'Stone!Sparrow70Sky'])->assertOk();
    }
}
