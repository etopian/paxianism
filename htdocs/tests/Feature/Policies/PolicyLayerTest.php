<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Models\Persona;
use App\Models\Track;
use App\Models\User;
use App\Policies\Policy;
use Illuminate\Support\Facades\Gate;
use ReflectionClass;
use ReflectionMethod;

/**
 * The rules OF the authorization layer -- the guards that keep it
 * from drifting back into a pile of inline checks.
 *
 * These are the tests that fail when somebody reaches for a
 * permission outside a policy, or adds a Blade `@permission` (which
 * cannot express ownership), or forgets that the model is the
 * sanctioned API for the role lookups.
 */
class PolicyLayerTest extends PolicyTestCase
{
    /**
     * The directories the layer's rules apply to.
     */
    private const SCANNED = ['app', 'resources/views'];

    /**
     * The files that are ALLOWED to read a role or a permission.
     *
     * The policies read them (that is their job) and the user model
     * DEFINES them (that is the sanctioned API the policies call).
     */
    private const ALLOWED = [
        'app/Policies/',
        'app/Enums/',
        'app/Models/User.php',
    ];

    public function test_only_the_policies_read_the_permissions_and_the_roles(): void
    {
        $offenders = [];

        foreach ($this->scannedFiles() as $file) {
            if ($this->isAllowed($file)) {
                continue;
            }

            $contents = (string) file_get_contents($file);

            if (preg_match('/\bhasUserPermission\(|\bhasUserRole\(/', $contents) === 1) {
                $offenders[] = $file;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'Only the policies may read a role or a permission. Offenders: '.implode(', ', $offenders),
        );
    }

    public function test_the_blade_views_use_the_gate_and_not_the_permission_directive(): void
    {
        $offenders = [];

        foreach ($this->scannedFiles() as $file) {
            if (! str_contains($file, 'resources/views/')) {
                continue;
            }

            if (str_contains((string) file_get_contents($file), '@permission')) {
                $offenders[] = $file;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'The views must ask the gate (`@can`), not the permission directive. Offenders: '.implode(', ', $offenders),
        );
    }

    public function test_every_policy_extends_the_shared_base_class(): void
    {
        $offenders = [];

        foreach (glob(app_path('Policies/*.php')) ?: [] as $file) {
            $class = 'App\\Policies\\'.basename($file, '.php');

            if (! class_exists($class)) {
                continue;
            }

            // The base class itself is not a policy.
            if ($class === Policy::class) {
                continue;
            }

            if (! is_subclass_of($class, Policy::class)) {
                $offenders[] = $class;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'Every policy must extend `App\\Policies\\Policy`. Offenders: '.implode(', ', $offenders),
        );
    }

    public function test_no_policy_carries_a_blanket_super_admin_bypass(): void
    {
        $offenders = [];

        foreach (glob(app_path('Policies/*.php')) ?: [] as $file) {
            $contents = (string) file_get_contents($file);

            // A `before()` hook that returns true for everybody would
            // silently cancel every policy in the application.
            if (preg_match('/function\s+before\s*\(/', $contents) === 1) {
                $offenders[] = basename($file);
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'A policy may not carry a blanket bypass. Offenders: '.implode(', ', $offenders),
        );
    }

    public function test_every_ability_the_application_asks_for_exists(): void
    {
        // A typo in an ability name is invisible: the gate answers
        // "no" and the control simply disappears. This test walks
        // the calls the application makes and checks that every one
        // of them lands on a public policy method.
        $abilities = [];

        foreach ($this->scannedFiles() as $file) {
            $contents = (string) file_get_contents($file);

            if (preg_match_all("/(?:allows|can|authorize)\\('([a-zA-Z]+)'/", $contents, $matches) === false) {
                continue;
            }

            foreach ($matches[1] as $ability) {
                $abilities[$ability] = true;
            }
        }

        $this->assertNotEmpty($abilities, 'The scan found no ability call at all -- the walk is broken.');

        $policies = [];

        foreach (glob(app_path('Policies/*.php')) ?: [] as $file) {
            $class = 'App\\Policies\\'.basename($file, '.php');

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $policies[$method->getName()] = true;
            }
        }

        $missing = array_values(array_diff(array_keys($abilities), array_keys($policies)));

        $this->assertSame(
            [],
            $missing,
            'The gate was asked for abilities that no policy implements: '.implode(', ', $missing),
        );
    }

    public function test_the_gate_resolves_the_policies(): void
    {
        // The gate must be able to find a policy for the models the
        // application protects -- an explicit registration is needed
        // where the auto-discovery does not apply.
        foreach ([Track::class, Persona::class, User::class] as $model) {
            $this->assertNotNull(
                Gate::getPolicyFor($model),
                'The gate has no policy for '.$model,
            );
        }
    }

    /**
     * Every PHP file of the application (the policies included).
     *
     * @return list<string>
     */
    private function scannedFiles(): array
    {
        $files = [];

        foreach (self::SCANNED as $directory) {
            $path = base_path($directory);

            if (! is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            );

            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = str_replace(base_path().'/', '', $file->getPathname());
                }
            }
        }

        return $files;
    }

    /**
     * Whether the file is one of the few that may read a role.
     */
    private function isAllowed(string $file): bool
    {
        foreach (self::ALLOWED as $allowed) {
            if (str_starts_with($file, $allowed)) {
                return true;
            }
        }

        return false;
    }
}
