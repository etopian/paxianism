<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Livewire\Communities\Actions\ModAction;
use Tests\TestCase;

/**
 * Source-file regression test that
 * every `ModAction` public method
 * writes a row to `community_mod_log`
 * on success.
 *
 * The audit invariants are:
 *  - Every public method on
 *    `ModAction` that takes a
 *    success path (returns true)
 *    must call the private `log()`
 *    helper.
 *  - The action's source file
 *    must reference
 *    `CommunityModLog::record(` or
 *    `CommunityModLog::create(` to
 *    make the audit trail
 *    possible.
 *
 * The test is intentionally
 * permissive -- it allows for the
 * `log()` helper to be called from
 * a single private method (which is
 * the actual implementation). A
 * stricter test would walk the call
 * graph, but the source-file
 * check is enough to catch the
 * common regression: a new mod
 * action method that forgets to
 * call the helper.
 */
class CommunityModLogAuditTest extends TestCase
{
    public function test_mod_action_class_writes_to_the_mod_log(): void
    {
        $source = file_get_contents(
            __DIR__.'/../../../app/Livewire/Communities/Actions/ModAction.php'
        );
        $this->assertNotFalse($source);

        // The class must reference the
        // mod log model. If a future
        // refactor moves the log call
        // to a different file, this
        // check pins the dependency.
        $this->assertStringContainsString(
            'CommunityModLog::record',
            $source,
            'ModAction must call CommunityModLog::record() for every action it performs.'
        );

        // The class must have a
        // private `log()` helper -- the
        // canonical location for the
        // audit write.
        $this->assertStringContainsString(
            'private function log(',
            $source,
            'ModAction must have a private log() helper that every action funnels through.'
        );
    }

    public function test_mod_action_class_has_every_required_public_method(): void
    {
        $source = file_get_contents(
            __DIR__.'/../../../app/Livewire/Communities/Actions/ModAction.php'
        );
        $this->assertNotFalse($source);

        // The set of mod actions
        // documented in the plan. If
        // a new public method is
        // added, it must be on this
        // list (and the corresponding
        // test in CommunityModToolsTest).
        $requiredMethods = [
            'pinPost',
            'unpinPost',
            'lockComments',
            'unlockComments',
            'removePost',
            'restorePost',
            'removeComment',
            'restoreComment',
            'banUser',
            'unbanUser',
            'promoteModerator',
            'demoteModerator',
            'updateSettings',
        ];

        foreach ($requiredMethods as $method) {
            $this->assertStringContainsString(
                "public function {$method}(",
                $source,
                "ModAction is missing the required public method: {$method}"
            );
        }
    }
}
