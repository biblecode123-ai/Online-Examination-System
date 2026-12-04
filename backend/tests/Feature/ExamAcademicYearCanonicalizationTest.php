<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Server-side academic-year canonicalization on exam writes.
 *
 * The CMS picker sends canonical labels ("2017 E.C."), but any API client —
 * bulk scripts, imports, hand-rolled integrations — can write free text.
 * Locks in that POST/PUT /api/v1/exams canonicalize the label the same way
 * the CMS helper does, so the department-page year tabs (keyed on the numeric
 * core) never split one Ethiopian-calendar year across near-duplicate labels:
 *
 *   1. variant spellings collapse ("2017 ec" → "2017 E.C.") on create;
 *   2. whitespace collapses and whitespace-only input means "clear" (null);
 *   3. non-E.C. labels pass through structurally untouched ("2017/18");
 *   4. update canonicalizes too, and an absent key leaves the field alone;
 *   5. the helper's unit contract (key/normalize/canonicalValue).
 */
class ExamAcademicYearCanonicalizationTest extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
        // Fast path for slow local environments: BI_SKIP_MIGRATE=1 skips the
        // full re-migration and trusts an already-migrated test DB. Fixtures
        // are transaction-isolated and rolled back on teardown. CI and normal
        // runs never set this and take the standard RefreshDatabase path.
        if (env('BI_SKIP_MIGRATE')) {
            $database = $this->app->make('db');
            $database->connection()->beginTransaction();
            $this->beforeApplicationDestroyed(function () use ($database) {
                $database->connection()->rollBack();
            });
            return;
        }
        try {
            $this->beforeRefreshingDatabase();
            $this->usingInMemoryDatabase()
                ? $this->refreshInMemoryDatabase()
                : $this->refreshTestDatabase();
            $this->afterRefreshingDatabase();
        } catch (QueryException) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        } catch (\BadMethodCallException) {
            $this->markTestSkipped('SQLite cannot drop foreign keys during migrations — requires MySQL');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
        Cache::flush();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /* ── fixtures ────────────────────────────────────────────── */

    private function roleId(string $slug): int
    {
        return (int) DB::table('roles')->where('slug', $slug)->value('id');
    }

    private function adminUser(): User
    {
        return User::factory()->create(['role_id' => $this->roleId('admin')]);
    }

    /** Minimal valid exam payload (category is the only required relation). */
    private function examPayload(array $overrides = []): array
    {
        $catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Year Canon Cat', 'slug' => 'year-canon-cat-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return array_merge([
            'exam_title' => 'Year Canon Exam ' . uniqid(),
            'category_id' => $catId,
            'total_time' => 60,
            'passing_percentage' => 50,
            'is_active' => true,
        ], $overrides);
    }

    private function createExam(array $overrides = []): int
    {
        $res = $this->actingAs($this->adminUser(), 'sanctum')
            ->postJson('/api/v1/exams', $this->examPayload($overrides));

        $res->assertStatus(201);

        // Store returns the ExamResource under `data`.
        return (int) $res->json('data.id');
    }

    /* ── create ──────────────────────────────────────────────── */

    public function test_create_collapses_ec_variant_spellings_to_canonical_label(): void
    {
        $id = $this->createExam(['academic_year' => '2017 ec']);

        $this->assertSame('2017 E.C.', DB::table('exams')->where('id', $id)->value('academic_year'));
    }

    public function test_create_canonicalizes_punctuated_and_spaced_variants(): void
    {
        foreach (['2017 e.c.', '2017EC', '  2017   EC  '] as $variant) {
            $id = $this->createExam(['academic_year' => $variant]);

            $this->assertSame(
                '2017 E.C.',
                DB::table('exams')->where('id', $id)->value('academic_year'),
                "Variant [{$variant}] did not canonicalize"
            );
        }
    }

    public function test_create_whitespace_only_year_is_stored_as_null(): void
    {
        $id = $this->createExam(['academic_year' => '   ']);

        $this->assertNull(DB::table('exams')->where('id', $id)->value('academic_year'));
    }

    public function test_create_leaves_non_ec_labels_structurally_untouched(): void
    {
        // "2017/18" has no trailing E.C. suffix: whitespace collapses, the
        // numeric core and format stay exactly as sent.
        $id = $this->createExam(['academic_year' => '2017/18']);

        $this->assertSame('2017/18', DB::table('exams')->where('id', $id)->value('academic_year'));
    }

    /* ── update ──────────────────────────────────────────────── */

    public function test_update_canonicalizes_variant_labels(): void
    {
        $id = $this->createExam(['academic_year' => '2012']);
        $admin = $this->adminUser();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/exams/{$id}", ['academic_year' => '2012 ec'])
            ->assertStatus(200);

        $this->assertSame('2012 E.C.', DB::table('exams')->where('id', $id)->value('academic_year'));
    }

    public function test_update_whitespace_only_year_clears_the_field(): void
    {
        $id = $this->createExam(['academic_year' => '2012 E.C.']);
        $admin = $this->adminUser();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/exams/{$id}", ['academic_year' => '   '])
            ->assertStatus(200);

        $this->assertNull(DB::table('exams')->where('id', $id)->value('academic_year'));
    }

    public function test_update_without_year_key_leaves_existing_label_untouched(): void
    {
        $id = $this->createExam(['academic_year' => '2013 E.C.']);
        $admin = $this->adminUser();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/exams/{$id}", ['exam_title' => 'Retitled ' . uniqid()])
            ->assertStatus(200);

        $this->assertSame('2013 E.C.', DB::table('exams')->where('id', $id)->value('academic_year'));
    }

    /* ── helper unit contract ────────────────────────────────── */

    public function test_helper_key_groups_variants_by_numeric_core(): void
    {
        $this->assertSame('2017', \App\Support\AcademicYear::key('2017 E.C.'));
        $this->assertSame('2017', \App\Support\AcademicYear::key('2017 ec'));
        $this->assertSame('2017', \App\Support\AcademicYear::key('2017/18'));

        // Text labels group case-insensitively with collapsed whitespace.
        $this->assertSame('foundation year', \App\Support\AcademicYear::key('  Foundation   Year '));

        $this->assertNull(\App\Support\AcademicYear::key(null));
        $this->assertNull(\App\Support\AcademicYear::key('   '));
    }

    public function test_helper_normalize_converges_ec_suffixes(): void
    {
        $this->assertSame('2017 E.C.', \App\Support\AcademicYear::normalize('2017 ec'));
        $this->assertSame('2017 E.C.', \App\Support\AcademicYear::normalize('2017e.c.'));
        $this->assertSame('2018 E.C.', \App\Support\AcademicYear::normalize("2018\tE.C."));

        // A year with no suffix keeps the collapsed-whitespace form.
        $this->assertSame('2017/18', \App\Support\AcademicYear::normalize(' 2017/18 '));

        $this->assertSame('', \App\Support\AcademicYear::normalize('   '));
        $this->assertSame('', \App\Support\AcademicYear::normalize(null));
    }

    public function test_helper_canonical_value_maps_blank_to_null(): void
    {
        $this->assertSame('2017 E.C.', \App\Support\AcademicYear::canonicalValue('2017 e.c.'));
        $this->assertNull(\App\Support\AcademicYear::canonicalValue(''));
        $this->assertNull(\App\Support\AcademicYear::canonicalValue('  '));
        $this->assertSame('Foundation', \App\Support\AcademicYear::canonicalValue('Foundation'));
    }
}
