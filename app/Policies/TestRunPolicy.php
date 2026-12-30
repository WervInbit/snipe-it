<?php

namespace App\Policies;

use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkflowProfile;

class TestRunPolicy
{
    public function update(User $user, TestRun $testRun): bool
    {
        $testRun->loadMissing(['asset', 'profile']);

        return ($user->isAdmin() || $user->hasAccess('tests.edit_runs'))
            && $testRun->asset
            && $user->can('view', $testRun->asset)
            && $testRun->workflows(withReplaced: false)
                ->every(fn (WorkflowProfile $profile): bool => $profile->canBeExecutedBy($user));
    }

    public function delete(User $user, TestRun $testRun): bool
    {
        return $user->hasAccess('tests.delete')
            || $user->hasAccess('supervisor')
            || $user->hasAccess('admin');
    }
}
