<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;

class UnsubscribeController extends Controller
{
    /**
     * Stop the new image emails for the user the signed link was made for.
     */
    public function __invoke(User $user): View
    {
        $user->forceFill(['notify_new_photos' => false])->save();

        return view('notifications.unsubscribed');
    }
}
