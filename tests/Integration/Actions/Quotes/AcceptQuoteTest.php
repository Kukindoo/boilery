<?php

namespace Tests\Integration\Actions\Quotes;

use App\Actions\Quotes\AcceptQuote;
use App\Enums\BoilerManufacturers;
use App\Enums\FileTypes;
use App\Enums\Permissions;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\User;
use App\Models\Work;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\Integration\IntegrationTestCase;

class AcceptQuoteTest extends IntegrationTestCase
{
    public static function usersWithoutEditAllPermission(): array
    {
        return [
            'guest' => [false],
            'user with only edit-own permission' => [true],
        ];
    }

    public function test_logs_acceptance_and_work_creation_once_with_admin_as_causer(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $quote = Quote::factory()->forCustomer(User::factory()->customer())->create();
        $action = app(AcceptQuote::class);

        $action->handle($quote);

        try {
            $action->handle($quote);
            $this->fail('Repeated acceptance should be forbidden.');
        } catch (AuthorizationException) {
            $this->assertSame(QuoteStatus::ACCEPTED, $quote->fresh()->status);
            $this->assertDatabaseCount('works', 1);
        }

        $acceptance = Activity::inLog('quotes')->where('description', 'Quote accepted')->sole();
        $this->assertTrue($acceptance->subject->is($quote));
        $this->assertTrue($acceptance->causer->is($admin));

        $creation = Activity::inLog('works')->where('description', 'Work created from accepted quote')->sole();
        $this->assertTrue($creation->subject->is($quote->issue->works()->sole()));
        $this->assertTrue($creation->causer->is($admin));
        $this->assertSame($quote->id, $creation->getProperty('quote_id'));
    }

    public function test_user_with_edit_all_permission_accepts_quote_and_creates_work_for_its_customer(): void
    {
        $this->freezeTime();
        $role = Role::create(['name' => 'Quote acceptor', 'guard_name' => 'web']);
        $role->givePermissionTo(Permissions::QUOTE_EDIT_ALL->label());
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);
        $quote = Quote::factory()->forCustomer(User::factory()->customer())->create([
            'boiler_manufacturer' => BoilerManufacturers::DRAZICE,
            'boiler_type' => 'OKCE 125',
            'boiler_serial_number' => 'SERIAL-123',
            'message' => 'Water does not heat up.',
            'under_warranty' => true,
        ]);

        $acceptedQuote = app(AcceptQuote::class)->handle($quote);

        $this->assertSame($quote->issue_id, $acceptedQuote->issue_id);
        $this->assertSame(QuoteStatus::ACCEPTED, $quote->fresh()->status);
        $this->assertDatabaseHas('works', [
            'issue_id' => $quote->issue_id,
            'order_id' => 'QUOTE-' . $quote->id,
            'type_of_product' => 'OKCE 125',
            'boiler_manufacturer' => 'drazice',
            'type_number' => null,
            'serial_number' => 'SERIAL-123',
            'reported_problem' => 'Water does not heat up.',
            'warranty_accepted' => false,
            'work_accepted_at' => now()->toDateString(),
        ]);
        $this->assertDatabaseCount('works', 1);
    }

    public function test_acceptance_keeps_unknown_manufacturer_and_product_type_nullable(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $quote = Quote::factory()->forCustomer(User::factory()->customer())->create([
            'boiler_manufacturer' => null,
            'boiler_type' => null,
        ]);

        $accepted = app(AcceptQuote::class)->handle($quote);

        $this->assertNull($accepted->boiler_manufacturer);
        $this->assertNull($accepted->type_of_product);
    }

    public function test_acceptance_links_all_quote_files_to_its_work_and_preserves_other_quote_files(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $quote = Quote::factory()->forCustomer(User::factory()->customer())->create();
        $otherQuote = Quote::factory()->create();
        $attributes = [
            'original_name' => 'receipt.jpg',
            'file_type' => FileTypes::RECEIPT,
            'extension' => 'jpg',
            'size' => 16,
            'mime_type' => 'image/jpeg',
            'path' => 'quotes/receipt.jpg',
            'label' => 'Receipt',
        ];
        $files = $quote->files()->createMany([$attributes, $attributes]);
        $otherFile = $otherQuote->files()->create($attributes);

        $acceptedQuote = app(AcceptQuote::class)->handle($quote);

        foreach ($files as $file) {
            $this->assertTrue($file->isAttachedTo($quote));
            $this->assertTrue($file->isAttachedTo($acceptedQuote));
            $this->assertSame($attributes['path'], $file->fresh()->path);
        }
        $this->assertSame(2, $acceptedQuote->files()->count());
        $this->assertTrue($otherFile->isAttachedTo($otherQuote));
        $this->assertFalse($otherFile->isAttachedTo($acceptedQuote));
        $this->assertDatabaseCount('files', 3);
    }

    #[DataProvider('usersWithoutEditAllPermission')]
    public function test_forbids_acceptance_without_edit_all_permission(bool $authenticated): void
    {
        if ($authenticated) {
            $this->actingAs(User::factory()->customer()->create());
        }
        $quote = Quote::factory()->forCustomer(User::factory()->customer())->create();

        try {
            app(AcceptQuote::class)->handle($quote);
            $this->fail('Acceptance should be forbidden.');
        } catch (AuthorizationException) {
            $this->assertSame(QuoteStatus::NEW, $quote->fresh()->status);
            $this->assertDatabaseCount('works', 0);
        }
    }

    public function test_repeated_acceptance_is_forbidden_and_preserves_archived_work(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $quote = Quote::factory()->forCustomer(User::factory()->customer())->create();
        $action = app(AcceptQuote::class);
        $action->handle($quote);
        $work = $quote->issue->works()->firstOrFail();
        $work->update(['notes' => 'Keep mechanic notes.']);
        $work->delete();

        try {
            $action->handle($quote);
            $this->fail('Repeated acceptance should be forbidden.');
        } catch (AuthorizationException) {
            $this->assertSame(QuoteStatus::ACCEPTED, $quote->fresh()->status);
        }

        $this->assertDatabaseCount('works', 1);
        $this->assertDatabaseHas('works', ['id' => $work->id, 'notes' => 'Keep mechanic notes.']);
        $this->assertSoftDeleted($work);
        $this->assertSame(QuoteStatus::ACCEPTED, $quote->fresh()->status);
    }

    public function test_work_creation_failure_rolls_back_quote_acceptance(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $quote = Quote::factory()->forCustomer(User::factory()->customer())->create();
        Work::factory()->create(['order_id' => 'QUOTE-' . $quote->id]);

        try {
            app(AcceptQuote::class)->handle($quote);
            $this->fail('The conflicting order ID should prevent work creation.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('activity_log', ['description' => 'Quote accepted']);
            $this->assertDatabaseMissing('activity_log', ['description' => 'Work created from accepted quote']);
            $this->assertSame(QuoteStatus::NEW, $quote->fresh()->status);
            $this->assertDatabaseMissing('works', ['issue_id' => $quote->issue_id]);
            $this->assertDatabaseCount('works', 1);
        }
    }

    public function test_accepting_multiple_quotes_on_an_issue_creates_distinct_works(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $existing = Work::factory()->create();
        $firstQuote = Quote::factory()->for($existing->issue)->create();
        $secondQuote = Quote::factory()->for($existing->issue)->create();

        $first = app(AcceptQuote::class)->handle($firstQuote);
        $second = app(AcceptQuote::class)->handle($secondQuote);

        $this->assertSame($existing->issue_id, $first->issue_id);
        $this->assertSame($existing->issue_id, $second->issue_id);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(3, $existing->issue->works()->count());
        $this->assertSame(QuoteStatus::ACCEPTED, $firstQuote->fresh()->status);
        $this->assertSame(QuoteStatus::ACCEPTED, $secondQuote->fresh()->status);
    }

    public function test_admin_cannot_accept_archived_quote(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $quote = Quote::factory()->forCustomer(User::factory()->customer())->create();
        $quote->delete();

        $this->expectException(AuthorizationException::class);

        app(AcceptQuote::class)->handle($quote);
    }
}
