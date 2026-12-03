<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;

/**
 * Gemeinsames Setup für Docs-Tests (sqlite :memory: in /app mit vendor/martin3r/platform-core).
 * Lädt das Modul aus DOCS_MODULE_PATH, spielt Core- und Modul-Migrationen ein und registriert den Provider.
 */
trait DocsTestHarness
{
    protected string $module;

    protected function bootDocs(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        $this->module = getenv('DOCS_MODULE_PATH') ?: dirname(__DIR__, 2);
        $module = $this->module;
        spl_autoload_register(function ($c) use ($module) {
            $p = 'Platform\\Docs\\';
            if (str_starts_with($c, $p)) {
                $f = $module . '/src/' . str_replace('\\', '/', substr($c, strlen($p))) . '.php';
                if (is_file($f)) {
                    require $f;
                }
            }
        });

        $files = array_merge(
            glob(base_path('vendor/martin3r/platform-core/database/migrations/*.php')),
            glob(base_path('vendor/martin3r/platform-notifications/database/migrations/*.php')) ?: [],
            glob($module . '/database/migrations/*.php'),
        );
        usort($files, fn ($a, $b) => strcmp(basename($a), basename($b)));
        foreach ($files as $f) {
            try {
                (require $f)->up();
            } catch (\Throwable $e) {
                // Fremd-Migrationen, die auf sqlite nicht laufen, ignorieren
            }
        }
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('docs_documents'), 'docs_documents fehlt');

        $this->app->register(\Platform\Docs\DocsServiceProvider::class);
        $this->app['view']->addNamespace('docs', $module . '/resources/views');
    }

    /** @return array{user:\Platform\Core\Models\User, team:\Platform\Core\Models\Team, teamId:int, other:\Platform\Core\Models\User} */
    protected function seedUsers(): array
    {
        $U = \Platform\Core\Models\User::class;
        $user = $U::create(['name' => 'Martin', 'email' => 'm@x.test', 'password' => 'x']);
        $other = $U::create(['name' => 'Fremd', 'email' => 'o@x.test', 'password' => 'x']);
        $teamId = DB::table('teams')->insertGetId(['name' => 'T1', 'user_id' => $user->id, 'personal_team' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('team_user')->insert(['team_id' => $teamId, 'user_id' => $user->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        $user->forceFill(['current_team_id' => $teamId])->save();
        $user = $user->fresh();
        $this->actingAs($user);

        return ['user' => $user, 'team' => \Platform\Core\Models\Team::find($teamId), 'teamId' => $teamId, 'other' => $other];
    }

    protected function tool(string $class, array $args, \Platform\Core\Contracts\ToolContext $ctx)
    {
        $cls = '\\Platform\\Docs\\Tools\\' . $class;

        return (new $cls())->execute($args, $ctx);
    }
}
