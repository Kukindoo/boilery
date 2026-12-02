<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Enums\Permissions;
use App\Livewire\Issues\IssuesTable;
use App\Models\Issue;
use App\Models\Quote;
use App\Models\User;
use App\Models\Work;
use Livewire\Livewire;
use Spatie\LaravelPdf\Facades\Pdf;

class IssuesPdfExportTest extends FeatureTestCase
{
    public function test_open_export_ignores_filters_and_uses_latest_available_details(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = User::factory()->create(['name' => 'Jan Novák', 'phone' => '123456789', 'address' => null]);
        $issue = Issue::factory()->for($customer)->create();
        Work::factory()->for($issue)->create(['reported_problem' => 'Starší zpráva', 'created_at' => now()->subDay()]);
        Work::factory()->for($issue)->create([
            'type_of_product' => 'Typ ze zakázky',
            'reported_problem' => null,
            'warranty_accepted' => false,
        ]);
        Quote::factory()->for($issue)->create(['message' => 'Starší poptávka', 'created_at' => now()->subDay()]);
        Quote::factory()->for($issue)->create(['address' => 'Praha 1', 'message' => 'Nová zpráva', 'under_warranty' => true]);
        $quoteOnly = Issue::factory()->for(User::factory()->state(['name' => 'Eva Dvořáková']))->create();
        Quote::factory()->for($quoteOnly)->create([
            'first_name' => 'Jana',
            'last_name' => 'Nová',
            'phone' => '987654321',
            'address' => 'Brno',
            'boiler_type' => 'Typ z poptávky',
            'message' => 'Pouze poptávka',
            'under_warranty' => true,
        ]);
        Issue::factory()->for(User::factory()->state(['name' => 'Petr Veselý']))->create();
        $closed = Issue::factory()->create(['status' => IssueStatus::CLOSED]);
        Quote::factory()->for($closed)->create(['message' => 'Uzavřený případ']);
        $archived = Issue::factory()->create();
        Quote::factory()->for($archived)->create();
        $archived->delete();
        Pdf::fake();

        Livewire::test(IssuesTable::class)
            ->set('search', 'no matching issue')
            ->set('selectedStatuses', [IssueStatus::CLOSED->value])
            ->call('downloadOpenIssues')
            ->assertFileDownloaded('otevrene-pripady.pdf');

        Pdf::assertViewHas('rows', [
            [
                'name' => 'Jan Novák',
                'phone' => '123456789',
                'address' => 'Praha 1',
                'boiler' => 'Typ ze zakázky',
                'message' => 'Nová zpráva',
                'warranty' => false,
            ],
            [
                'name' => 'Eva Dvořáková',
                'phone' => '987654321',
                'address' => 'Brno',
                'boiler' => 'Typ z poptávky',
                'message' => 'Pouze poptávka',
                'warranty' => true,
            ],
            [
                'name' => 'Petr Veselý',
                'phone' => null,
                'address' => null,
                'boiler' => null,
                'message' => null,
                'warranty' => null,
            ],
        ]);
    }

    public function test_selection_and_bulk_toggle_span_pages(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $issues = Issue::factory()->count(16)->create();
        $first = $issues->first();
        $last = $issues->last();
        $closed = Issue::factory()->create(['status' => IssueStatus::CLOSED]);
        Quote::factory()->for($first)->create(['message' => 'První vybraný']);
        Quote::factory()->for($last)->create(['message' => 'Druhý vybraný']);
        Quote::factory()->for($issues[1])->create(['message' => 'Nevybraný']);
        Pdf::fake();

        $table = Livewire::test(IssuesTable::class)
            ->assertDontSee('Vybrat případ #' . $last->id)
            ->call('toggleIssueSelection', $first->id)
            ->call('nextPage')
            ->assertSee('Vybrat případ #' . $last->id)
            ->call('toggleIssueSelection', $last->id)
            ->call('downloadSelectedIssues')
            ->assertFileDownloaded('vybrane-pripady.pdf');

        Pdf::assertSee(['První vybraný', 'Druhý vybraný']);
        Pdf::assertDontSee('Nevybraný');

        $table->call('toggleAllIssues')
            ->assertSet('selectedIssues', fn (array $selected): bool => count($selected) === 16 && ! isset($selected[$closed->id]))
            ->call('toggleAllIssues')
            ->assertSet('selectedIssues', [])
            ->call('downloadSelectedIssues')
            ->assertNoFileDownloaded();
    }

    public function test_filtered_export_contains_only_issues_on_the_current_page(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = User::factory()->create(['name' => 'Zákazník pro PDF']);
        $open = Issue::factory()->for($customer)->create();
        Quote::factory()->for($open)->create(['message' => 'Vyloučený stav']);
        $other = Issue::factory()->create(['status' => IssueStatus::CLOSED]);
        Quote::factory()->for($other)->create(['message' => 'Vyloučený zákazník']);
        $issues = Issue::factory()->for($customer)->count(16)->create(['status' => IssueStatus::CLOSED]);
        Quote::factory()->for($issues->first())->create(['message' => 'Případ z druhé strany']);
        Quote::factory()->for($issues->last())->create(['message' => 'Případ z první strany']);
        Pdf::fake();

        Livewire::test(IssuesTable::class)
            ->set('search', 'Zákazník pro PDF')
            ->set('selectedStatuses', [IssueStatus::CLOSED->value])
            ->call('sort', 'id')
            ->call('nextPage')
            ->call('downloadFilteredIssues')
            ->assertFileDownloaded('filtrovane-pripady.pdf');

        Pdf::assertSee('Případ z druhé strany');
        Pdf::assertDontSee(['Případ z první strany', 'Vyloučený stav', 'Vyloučený zákazník']);
    }

    public function test_open_export_generates_a_landscape_a4_pdf(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Issue::factory()->create();

        $download = Livewire::test(IssuesTable::class)
            ->call('downloadOpenIssues')
            ->assertFileDownloaded('otevrene-pripady.pdf')
            ->effects['download'];

        $this->assertSame('application/pdf', $download['contentType']);
        $this->assertStringContainsString('/MediaBox [0.000 0.000 841.890 595.280]', base64_decode($download['content']));
    }

    public function test_issue_view_permission_alone_does_not_allow_exports(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(Permissions::ISSUE_VIEW_ALL->label());
        $this->actingAs($viewer);

        Livewire::test(IssuesTable::class)
            ->assertDontSee('Stáhnout otevřené')
            ->call('downloadOpenIssues')
            ->assertForbidden();
    }
}
