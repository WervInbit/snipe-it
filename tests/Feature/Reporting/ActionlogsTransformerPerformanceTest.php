<?php

namespace Tests\Feature\Reporting;

use App\Http\Transformers\ActionlogsTransformer;
use App\Models\Location;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActionlogsTransformerPerformanceTest extends TestCase
{
    public function testUnrelatedHistoryMetadataDoesNotLoadEveryLookupTable(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $result = (new ActionlogsTransformer())->changedInfo([
            'notes' => [
                'old' => 'Before',
                'new' => 'After',
            ],
        ]);

        $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        DB::disableQueryLog();

        $this->assertSame([
            'notes' => [
                'old' => 'Before',
                'new' => 'After',
            ],
        ], $result);
        $this->assertStringNotContainsString('locations', $queries);
        $this->assertStringNotContainsString('suppliers', $queries);
        $this->assertStringNotContainsString('models', $queries);
        $this->assertStringNotContainsString('status_labels', $queries);
        $this->assertStringNotContainsString('companies', $queries);
    }

    public function testReferencedHistoryMetadataLoadsOnlyTheNamedLookupIds(): void
    {
        $selected = Location::factory()->create(['name' => 'History Warehouse']);
        $unrelated = Location::factory()->create(['name' => 'Unrelated Warehouse']);
        $selected->delete();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $result = (new ActionlogsTransformer())->changedInfo([
            'location_id' => [
                'old' => '',
                'new' => (string) $selected->id,
            ],
        ]);

        $locationQueries = collect(DB::getQueryLog())
            ->filter(fn (array $query) => str_contains($query['query'], 'locations'))
            ->values();
        DB::disableQueryLog();

        $this->assertCount(1, $locationQueries);
        $this->assertContains((string) $selected->id, array_map('strval', $locationQueries[0]['bindings']));
        $this->assertNotContains((string) $unrelated->id, array_map('strval', $locationQueries[0]['bindings']));
        $this->assertStringContainsString(
            'History Warehouse',
            $result[trans('admin/locations/message.current_location')]['new']
        );
    }
}
