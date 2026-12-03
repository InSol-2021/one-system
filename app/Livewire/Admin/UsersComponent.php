<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Url;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Models\AuditLog;
use App\Models\User;
use App\Rules\PasswordComplexity;
use App\Livewire\Concerns\AuthorizesAdmin;

class UsersComponent extends Component
{
    use WithPagination;
    use AuthorizesAdmin;

    public const USERNAME_MAX = 50;
    public const NAME_MAX = 100;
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

    protected $paginationTheme = 'tailwind';

    protected function rules()
    {
        $ignoreId = $this->showEditModal ? $this->selectedUserId : null;

        // Format rules apply to new or changed usernames only, so editing a
        // legacy account whose username predates the policy still works.
        $original = $ignoreId ? User::whereKey($ignoreId)->value('username') : null;
        $usernameRules = ['required', 'string', 'max:' . self::USERNAME_MAX];
        if ($original === null || $original !== trim((string) $this->username)) {
            $usernameRules = array_merge($usernameRules, ['min:3', 'regex:/^[A-Za-z0-9._@-]+$/']);
        }
        $usernameRules[] = $this->caseInsensitiveUnique('username', $ignoreId);

        return [
            'username' => $usernameRules,
            'email' => [
                'required', 'string', 'email:rfc', 'max:' . self::EMAIL_MAX,
                $this->caseInsensitiveUnique('email', $ignoreId),
            ],
            'role' => ['required', Rule::in(['admin', 'user'])],
            'first_name' => ['nullable', 'string', 'max:' . self::NAME_MAX],
            'last_name' => ['nullable', 'string', 'max:' . self::NAME_MAX],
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
            'email.email' => 'Enter a valid email address, e.g. name@example.com.',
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
        $user = User::find($userId);

        if (! $user) {
            session()->flash('error', 'That user no longer exists.');

            return;
        }

        $this->resetForm();
        $this->selectedUserId = $user->id;
        $this->username = $user->username;
        $this->email = $user->email;
        $this->role = $user->role;
        $this->first_name = $user->first_name ?? '';
        $this->last_name = $user->last_name ?? '';
        $this->showEditModal = true;
    }

    public function openDeleteModal($userId)
    {
        $user = User::find($userId);

        if (! $user) {
            session()->flash('error', 'That user no longer exists.');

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

        if ($this->processing) {
            return;
        }

        $user = User::find($this->selectedUserId);

        if (! $user) {
            $this->closeModals();
            session()->flash('error', 'That user no longer exists.');

            return;
        }

        $this->normalizeInput();
        $this->validate();

        if ($user->role === 'admin' && $this->role !== 'admin' && $this->isLastAdmin($user)) {
            $this->addError('role', 'This is the only admin account. Promote another user to admin first.');

            return;
        }

        if ((int) $user->id === (int) $this->actingUserId() && $this->role !== 'admin') {
            $this->addError('role', 'You cannot remove your own admin role.');

            return;
        }

        $this->processing = true;

        try {
            $before = $user->only(['username', 'email', 'role', 'first_name', 'last_name']);

            $updateData = [
                'username' => $this->username,
                'email' => $this->email,
                'role' => $this->role,
                'first_name' => $this->first_name ?: null,
                'last_name' => $this->last_name ?: null,
            ];

            $passwordChanged = ! empty($this->password);

            if ($passwordChanged) {
                $updateData['password'] = Hash::make($this->password);
                $updateData['password_changed_at'] = now();
                $updateData['remember_token'] = Str::random(60);
            }

            $user->forceFill($updateData)->save();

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

        if ($this->processing) {
            return;
        }

        $user = User::find($this->selectedUserId);

        if (! $user) {
            $this->closeModals();
            session()->flash('error', 'That user no longer exists.');

            return;
        }

        if ((int) $user->id === (int) $this->actingUserId()) {
            $this->closeModals();
            session()->flash('error', 'You cannot delete your own account.');

            return;
        }

        if ($user->role === 'admin' && $this->isLastAdmin($user)) {
            $this->closeModals();
            session()->flash('error', 'You cannot delete the only admin account.');

            return;
        }

        $this->processing = true;

        try {
            $username = $user->username;

            DB::transaction(function () use ($user) {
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

    private function normalizeInput(): void
    {
        $this->username = trim((string) $this->username);
        $this->email = mb_strtolower(trim((string) $this->email));
        $this->first_name = trim((string) $this->first_name);
        $this->last_name = trim((string) $this->last_name);
    }

    private function caseInsensitiveUnique(string $column, $ignoreId = null)
    {
        return function ($attribute, $value, $fail) use ($column, $ignoreId) {
            $exists = User::query()
                ->whereRaw("LOWER({$column}) = ?", [mb_strtolower(trim((string) $value))])
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists();

            if ($exists) {
                $fail($column === 'email'
                    ? 'This email address is already in use.'
                    : 'This username is already taken.');
            }
        };
    }

    private function isLastAdmin(User $user): bool
    {
        return User::where('role', 'admin')->where('id', '!=', $user->id)->doesntExist();
    }

    private function actingUserId()
    {
        return session('user_id') ?? auth()->id();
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
        $this->selectedUserId = null;
        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function render()
    {
        $term = trim((string) $this->search);
        $query = User::query()->orderBy('created_at', 'desc');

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
            'totalUsers' => (int) $roleCounts->sum(),
            'adminUsers' => (int) ($roleCounts['admin'] ?? 0),
            'regularUsers' => (int) ($roleCounts['user'] ?? 0),
            'hasFilters' => $term !== '' || $this->roleFilter !== '',
        ]);
    }
}
