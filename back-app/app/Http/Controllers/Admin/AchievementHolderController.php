<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\{Achievement, User};
use App\Rewards\AchievementService;
use Illuminate\Http\Request;

/** Détenteurs d'un succès : les voir, l'attribuer à un joueur inscrit, le lui retirer (avec ce qu'il donne). */
class AchievementHolderController extends Controller
{
    public function __construct(private readonly AchievementService $achievements) {}

    /** Les plus récents d'abord. */
    public function index(Achievement $achievement)
    {
        return AdminUserResource::collection($achievement->holders()->orderByPivot('earned_at', 'desc')->limit(200)->get());
    }

    public function store(Request $request, Achievement $achievement)
    {
        $data = $request->validate(['user_id' => 'required|integer|exists:users,id']);
        $user = User::findOrFail($data['user_id']);
        abort_if($user->is_guest, 422, 'Un invité ne peut pas recevoir de succès.');

        $this->achievements->grant($user, $achievement);

        return $this->index($achievement);
    }

    public function destroy(Achievement $achievement, User $user)
    {
        $this->achievements->revoke($user, $achievement);

        return $this->index($achievement);
    }
}
