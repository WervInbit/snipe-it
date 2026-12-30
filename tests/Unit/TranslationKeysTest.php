<?php

namespace Tests\Unit;

use App\Services\ComponentLifecycleService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Tests\TestCase;

class TranslationKeysTest extends TestCase
{
    /** A key without a text shows up on the page as the key itself, such as "button.save". */
    public function testEveryTextThatIsAskedForByNameExists(): void
    {
        $missing = [];

        foreach ([...File::allFiles(resource_path('views')), ...File::allFiles(app_path())] as $file) {
            // Only whole keys: one that is put together while running can't be checked here.
            preg_match_all(
                '/(?<![\w>:$])(?:trans|trans_choice|__|@lang)\(\s*([\'"])([a-z][a-z0-9_\/-]*\.[A-Za-z0-9_.-]+)\1\s*[,)]/',
                $file->getContents(),
                $matches,
            );

            foreach (array_unique($matches[2]) as $key) {
                if (!Lang::has($key, 'en-US', false)) {
                    $missing[] = $key.' in '.$file->getRelativePathname();
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function testEveryKindOfComponentHistoryLineHasADutchText(): void
    {
        $dutch = json_decode(File::get(lang_path('nl-NL.json')), true, flags: JSON_THROW_ON_ERROR);
        $source = File::get((new \ReflectionClass(ComponentLifecycleService::class))->getFileName());
        preg_match_all('/events->write\(\$\w+, \'([a-z_]+)\'/', $source, $matches);

        $this->assertGreaterThan(10, count(array_unique($matches[1])));
        foreach (array_unique($matches[1]) as $type) {
            $this->assertArrayHasKey(Str::headline($type), $dutch);
        }
    }

    /** Behind the name of a step in the workflow list, with the longest date and a long name. */
    public function testWhatHappenedToAComponentFitsOnOneLineOfAPhone(): void
    {
        foreach (['nl-NL', 'en-US'] as $language) {
            foreach (['replaced', 'placed', 'removed', 'missing'] as $what) {
                $key = "tests.component_check_step_{$what}";
                $line = 'Toetsenbord: '.trans($key, ['date' => 'Wed Dec 30, 2026'], $language);

                $this->assertTrue(Lang::has($key, $language, false), $key);
                $this->assertLessThanOrEqual(45, mb_strlen($line), $line);
            }
        }
    }

    public function testTheDutchWorkflowListHasNoEnglishTexts(): void
    {
        $dutch = json_decode(File::get(lang_path('nl-NL.json')), true, flags: JSON_THROW_ON_ERROR);
        // The same word in both languages.
        $same = ['Start'];

        foreach (['tests/partials/workflow-progression', 'tests/partials/component-check-step'] as $view) {
            preg_match_all('/(?<!\w)__\(\'([^\']+)\'/', File::get(resource_path("views/{$view}.blade.php")), $matches);
            $this->assertNotEmpty($matches[1]);
            $this->assertSame([], array_values(array_diff($matches[1], array_keys($dutch), $same)), $view);
        }
    }
}
