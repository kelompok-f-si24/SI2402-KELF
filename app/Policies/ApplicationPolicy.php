<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;

class ApplicationPolicy
{
    /**
     * The applicant or the employer who owns the listing may view an application.
     */
    public function view(User $user, Application $application): bool
    {
        return $user->id === $application->user_id || $this->update($user, $application);
    }

    /**
     * Only the employer who owns the listing may change the application status.
     */
    public function update(User $user, Application $application): bool
    {
        return $user->isEmployer() && $user->company?->id === $application->jobListing->company_id;
    }
}
