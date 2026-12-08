<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    use LogsAudit;

    public function index()
    {
        $query = User::with('roles', 'permissions');

        if (request()->has('page')) {
            return UserResource::collection($query->paginate(request('per_page', 10)));
        }

        return UserResource::collection($query->get());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'status' => 'nullable|in:active,inactive',
            'roles' => 'nullable|array',
            'roles.*' => 'string|exists:roles,name',
        ]);

        $data['password'] = Hash::make($data['password']);

        abort_if(! empty($data['roles']) && ! $request->user()->hasRole('Port Manager'), 403, 'Only Port Managers can assign account roles.');
        $user = User::create($data);

        $this->logAudit('create', 'users', $user->id, null, $this->modelToArray($user, ['name', 'email', 'status']));

        if (! empty($data['roles'])) {
            $user->syncRoles($data['roles']);
        }

        return new UserResource($user->load('roles', 'permissions'));
    }

    public function show(User $user)
    {
        return new UserResource($user->load('roles', 'permissions'));
    }

    public function update(Request $request, User $user)
    {
        $actor = $request->user();
        $editingOwnAccount = $actor->is($user);
        abort_unless($editingOwnAccount || $actor->hasRole('Port Manager'), 403, 'Only Port Managers can edit another account.');

        $data = $request->validate([
            'name' => 'sometimes|required|string',
            'email' => 'sometimes|required|email|unique:users,email,'.$user->id,
            'password' => 'nullable|string|min:8',
            'status' => 'nullable|in:active,inactive',
            'roles' => 'nullable|array',
            'roles.*' => ['string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'current_password' => 'nullable|string',
        ]);

        if (isset($data['current_password'])) {
            if (! Hash::check($data['current_password'], $actor->password)) {
                return response()->json(['message' => 'Password is incorrect'], 422);
            }
        }

        $roles = $data['roles'] ?? null;
        abort_if($roles !== null && $editingOwnAccount, 403, 'You cannot change your own account roles.');
        unset($data['current_password'], $data['roles']);

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        return DB::transaction(function () use ($user, $data, $roles) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $oldValues = $this->modelToArray($user, ['name', 'email', 'status']);
            $oldValues['roles'] = $user->getRoleNames()->values()->all();

            $user->update($data);
            if ($roles !== null) {
                $user->syncRoles($roles);
            }
            $user->load('roles', 'permissions');

            $newValues = $this->modelToArray($user, ['name', 'email', 'status']);
            $newValues['roles'] = $user->getRoleNames()->values()->all();
            $this->logAudit('update', 'users', $user->id, $oldValues, $newValues);

            return new UserResource($user);
        });
    }

    public function destroy(User $user)
    {
        $this->logAudit('delete', 'users', $user->id, $this->modelToArray($user, ['name', 'email', 'status']), null);

        $user->delete();

        return response()->noContent();
    }
}
