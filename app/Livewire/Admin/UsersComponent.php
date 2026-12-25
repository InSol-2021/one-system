<?php

namespace App\Livewire\Admin;

use Closure;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Models\AuditLog;
use App\Models\User;
use App\Rules\AccountEmail;
use App\Rules\PasswordComplexity;
use App\Services\TwoFactorService;
use App\Support\SignInLimits;
use App\Livewire\Concerns\AuthorizesAdmin;

class UsersComponent extends Component
{
    use WithPagination;
    use AuthorizesAdmin;

    public const USERNAME_MAX = 50;
    public const NAME_MAX = 255;
    public const EMAIL_MAX = 255;
    public const PASSWORD_MAX = 255;

    #[Url(as: 'q', except: '')]
    public $search = '';

    #[Url(as: 'role', except: '')]
    public $roleFilter = '';

    public $showCreateModal = false;
    public $showEditModal = false;
    public $showDeleteModal = false;
    public $selectedUserId = null;
    public $processing = false;

    // Form fields
    public $username = '';
    public $email = '';
    public $password = '';
    public $password_confirmation = '';
    public $role = 'user';
    public $first_name = '';
    public $last_name = '';
    public $isActive = true;

    /** The account in the edit form was made by a visitor and waits for approval. */
    #[Locked]
    public $registeredItself = false;

    protected $paginationTheme = 'tailwind';

    protected function rules()
    {
        $ignoreId = $this->showEditModal ? $this->selectedUserId : null;

        // These rules apply to new or changed names and addresses only, so
        // editing a legacy account that predates the policy still works.
        $original = $ignoreId ? User::find($ignoreId) : null;
        $usernameRules = ['required', 'string'];
        if ($original?->username !== trim((string) $this->username)) {
            $usernameRules = array_merge($usernameRules, ['min:3', 'max:' . self::USERNAME_MAX, 'regex:/^[A-Za-z0-9._@-]+$/']);
        }
        $usernameRules[] = $this->notTaken($ignoreId);

        return [
            'username' => $usernameRules,
            'email' => [
                'required', 'string', 'max:' . self::EMAIL_MAX, new AccountEmail($original?->email),
                $this->notTaken($ignoreId),
            ],
            'role' => ['required', Rule::in(['admin', 'user'])],
            'first_name' => ['nullable', 'string', 'max:' . self::NAME_MAX],
            'last_name' => ['nullable', 'string', 'max:' . self::NAME_MAX],
            'isActive' => ['boolean'],
            'password' => array_merge(
                [$this->showCreateModal ? 'required' : 'nullable', 'string', 'max:' . self::PASSWORD_MAX, 'confirmed'],
                [new PasswordComplexity()]
            ),
        ];
    }

    protected function messages()
    {
        return [
            'username.regex' => 'Username may contain only letters, numbers, dots, @, hyphens and underscores.',
            'password.confirmed' => 'The password confirmation does not match.',
        ];
    }

    public function mount()
    {
        $this->authorizeAdmin();
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedRoleFilter()
    {
        if (! in_array($this->roleFilter, ['', 'admin', 'user'], true)) {
            $this->roleFilter = '';
        }

        $this->resetPage();
    }

    /**
     * Reset search and role filter in one round trip so the list can never
     * be left showing results for a filter that is no longer set.
     */
    public function clearFilters()
    {
        $this->search = '';
        $this->roleFilter = '';
        $this->resetPage();
    }

    public function openCreateModal()
    {
        $this->resetForm();
        $this->showCreateModal = true;
    }

    public function openEditModal($userId)
    {
        if (! $user = $this->findOther($userId)) {
            return;
        }

        $this->resetForm();
        $this->selectedUserId = $user->id;
        $this->username = $user->username;
        $this->email = $user->email;
        $this->role = $user->role;
        $this->first_name = $user->first_name ?? '';
        $this->last_name = $user->last_name ?? '';
        $this->isActive = (bool) $user->is_active;
        $this->registeredItself = ! $user->is_active
            && AuditLog::where(['user_id' => $user->id, 'action' => 'user_registration'])->exists();
        $this->showEditModal = true;
    }

    public function openDeleteModal($userId)
    {
        if (! $user = $this->findOther($userId)) {
            return;
        }

        $this->resetForm();
        $this->selectedUserId = $user->id;
        $this->username = $user->username;
        $this->email = $user->email;
        $this->showDeleteModal = true;
    }

    public function closeModals()
    {
        $this->showCreateModal = false;
        $this->showEditModal = false;
        $this->showDeleteModal = false;
        $this->resetForm();
    }

    public function createUser()
    {
        $this->authorizeAdmin();

        if ($this->processing) {
            return;
        }

        $this->normalizeInput();
        // Validate before taking the processing lock: a validation failure
        // must not leave the form permanently "busy".
        $this->validate();

        $this->processing = true;

        try {
            $user = User::create([
                'username' => $this->username,
                'email' => $this->email,
                'password' => Hash::make($this->password),
                'role' => $this->role,
                'first_name' => $this->first_name ?: null,
                'last_name' => $this->last_name ?: null,
                'is_active' => true,
            ]);

            $this->audit('user_created', 'create_user', "Created user {$user->username} ({$user->role})", $user, [
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role,
            ]);

            $this->closeModals();
            $this->resetPage();

            session()->flash('message', "User {$user->username} created successfully.");
        } catch (\Exception $e) {
            report($e);
            session()->flash('error', 'Failed to create user. Please try again.');
        } finally {
            $this->processing = false;
        }
    }

    public function updateUser()
    {
        $this->authorizeAdmin();

        if ($this->processing || ! $user = $this->findOther($this->selectedUserId)) {
            return;
        }

        $this->normalizeInput();
        $this->validate();

        $this->processing = true;

        try {
            $before = $user->only(['username', 'email', 'role', 'first_name', 'last_name', 'is_active']);

            $updateData = [
                'username' => $this->username,
                'email' => $this->email,
                'role' => $this->role,
                'first_name' => $this->first_name ?: null,
                'last_name' => $this->last_name ?: null,
                'is_active' => (bool) $this->isActive,
            ];

            $passwordChanged = ! empty($this->password);

            if ($passwordChanged) {
                $updateData['password'] = Hash::make($this->password);
                $updateData['password_changed_at'] = now();
                $updateData['remember_token'] = Str::random(60);
            }

            $this->whileStillAdmin(fn () => $user->forceFill($updateData)->save());

            $changes = array_keys(array_diff_assoc(
                array_map('strval', $user->only(array_keys($before))),
                array_map('strval', $before)
            ));

            $this->audit('user_updated', 'update_user', "Updated user {$user->username}", $user, [
                'username' => $user->username,
                'changed_fields' => $changes,
                'password_changed' => $passwordChanged,
                'previous_role' => $before['role'],
                'role' => $user->role,
                'is_active' => $user->is_active,
            ]);

            $this->closeModals();

            session()->flash('message', "User {$user->username} updated successfully.");
        } catch (\Exception $e) {
            report($e);
            session()->flash('error', 'Failed to update user. Please try again.');
        } finally {
            $this->processing = false;
        }
    }

    public function deleteUser()
    {
        $this->authorizeAdmin();

        if ($this->processing || ! $user = $this->findOther($this->selectedUserId)) {
            return;
        }

        $this->processing = true;

        try {
            $username = $user->username;

            $this->whileStillAdmin(function () use ($user) {
                // Audit before deleting: audit_logs.user_id is ON DELETE SET
                // NULL, so keep the identity in the details.
                $this->audit('user_deleted', 'delete_user', "Deleted user {$user->username}", $user, [
                    'username' => $user->username,
                    'email' => $user->email,
                    'role' => $user->role,
                ]);

                $user->delete();
            });

            $this->closeModals();
            $this->resetPage();

            session()->flash('message', "User {$username} deleted.");
        } catch (\Exception $e) {
            report($e);
            session()->flash('error', 'Failed to delete user. Please try again.');
        } finally {
            $this->processing = false;
        }
    }

    /** For somebody who lost the phone and the backup codes. */
    public function resetTwoFactor($userId, TwoFactorService $twoFactor)
    {
        $this->authorizeAdmin();

        if (! ($user = $this->findOther($userId))?->two_factor_enabled) {
            return;
        }

        $twoFactor->disable($user);
        $this->audit('user_updated', 'reset_two_factor', "Turned off two-factor authentication for {$user->username}", $user, [
            'username' => $user->username,
        ]);

        session()->flash('message', "{$user->username} can sign in without a two-factor code now and should set it up again.");
    }

    public function unlock($userId)
    {
        $this->authorizeAdmin();
        $user = User::find($userId);

        if (! $user) {
            return;
        }

        SignInLimits::unlock($user);
        $this->audit('user_updated', 'unlock_user', "Unlocked user {$user->username}", $user, [
            'username' => $user->username,
        ]);

        session()->flash('message', "{$user->username} can try to sign in again.");
    }

    private function normalizeInput(): void
    {
        $this->username = trim((string) $this->username);
        $this->email = mb_strtolower(trim((string) $this->email));
        $this->first_name = trim((string) $this->first_name);
        $this->last_name = trim((string) $this->last_name);
    }

    private function notTaken($ignoreId = null)
    {
        return function ($attribute, $value, $fail) use ($ignoreId) {
            if (User::isTaken((string) $value, $ignoreId)) {
                $fail($attribute === 'email'
                    ? 'This email address is already in use.'
                    : 'This username is already taken.');
            }
        };
    }

    /**
     * The account to change, or null after saying why not. This page asks for no
     * password. Admins change their own account on the profile page, which does:
     * an unlocked computer must not be enough to take it over.
     */
    private function findOther($userId): ?User
    {
        $user = User::find($userId);

        if ($user && ! $user->is(Auth::user())) {
            return $user;
        }

        $this->closeModals();
        session()->flash('error', $user ? 'Change your own account on your profile page.' : 'That user no longer exists.');

        return null;
    }

    /**
     * Two admins may take each other's rights away at the same moment. With all
     * admins locked, the second request waits for the first and is refused. So
     * there is always an admin left: the one who made the change.
     */
    private function whileStillAdmin(Closure $change): void
    {
        DB::transaction(function () use ($change) {
            $admins = User::active()->admins()->orderBy('id')->lockForUpdate()->pluck('id');
            abort_unless($admins->contains(Auth::id()), 403);
            $change();
        });
    }

    private function actingUserId()
    {
        return Auth::id();
    }

    private function audit(string $eventType, string $action, string $description, User $subject, array $details): void
    {
        AuditLog::record([
            // The acting admin; the subject user is identified in details.
            'user_id' => $this->actingUserId(),
            'event_type' => $eventType,
            'action' => $action,
            'description' => $description,
            'details' => $details + ['subject_user_id' => $subject->id],
            'success' => true,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }

    private function resetForm()
    {
        $this->username = '';
        $this->email = '';
        $this->password = '';
        $this->password_confirmation = '';
        $this->role = 'user';
        $this->first_name = '';
        $this->last_name = '';
        $this->isActive = true;
        $this->selectedUserId = null;
        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function render()
    {
        $term = trim((string) $this->search);
        $query = User::query()->orderByDesc('created_at')->orderByDesc('id');

        if ($term !== '') {
            // Escape LIKE wildcards so "%" or "_" match literally.
            $like = '%' . addcslashes(mb_strtolower($term), '%_\\') . '%';

            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(username) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) LIKE ?", [$like]);
            });
        }

        if (in_array($this->roleFilter, ['admin', 'user'], true)) {
            $query->where('role', $this->roleFilter);
        }

        $users = $query->paginate(15);

        $roleCounts = User::query()
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        return view('livewire.admin.users-component', [
            'users' => $users,
            'minutesLocked' => $users->getCollection()->mapWithKeys(
                fn (User $user) => [$user->id => SignInLimits::minutesLockedFor($user)]
            ),
            'totalUsers' => (int) $roleCounts->sum(),
            'adminUsers' => (int) ($roleCounts['admin'] ?? 0),
            'regularUsers' => (int) ($roleCounts['user'] ?? 0),
            'hasFilters' => $term !== '' || $this->roleFilter !== '',
        ]);
    }
}
