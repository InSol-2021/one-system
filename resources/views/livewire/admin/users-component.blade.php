<div class="relative">
    <div wire:loading.delay wire:target="search,sortBy,mount" class="absolute inset-0 bg-[var(--color-surface)]/75 z-40 flex items-center justify-center">
        <x-loading-overlay>Loading users...</x-loading-overlay>
    </div>

    @if (session()->has('message'))
        <div class="m-6 mb-0 os-alert os-alert-success">
            <i class="fa-solid fa-circle-check mt-0.5"></i>
            <p class="font-medium">{{ session('message') }}</p>
        </div>
    @endif

    @if (session()->has('error'))
        <div class="m-6 mb-0 os-alert os-alert-danger">
            <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
            <p class="font-medium">{{ session('error') }}</p>
        </div>
    @endif

    <div class="p-6 border-b border-[var(--color-line)]">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div class="os-card os-card-pad flex items-center gap-4">
                <span class="os-icon-tile os-icon-tile-ink">
                    <i class="fa-solid fa-user-group"></i>
                </span>
                <div>
                    <div class="text-2xl font-semibold tracking-tight">{{ $totalUsers }}</div>
                    <div class="text-sm text-[var(--color-muted)]">Total users</div>
                </div>
            </div>

            <div class="os-card os-card-pad flex items-center gap-4">
                <span class="os-icon-tile">
                    <i class="fa-solid fa-shield-halved"></i>
                </span>
                <div>
                    <div class="text-2xl font-semibold tracking-tight">{{ $adminUsers }}</div>
                    <div class="text-sm text-[var(--color-muted)]">Admin users</div>
                </div>
            </div>

            <div class="os-card os-card-pad flex items-center gap-4">
                <span class="os-icon-tile os-icon-tile-ink">
                    <i class="fa-solid fa-user"></i>
                </span>
                <div>
                    <div class="text-2xl font-semibold tracking-tight">{{ $regularUsers }}</div>
                    <div class="text-sm text-[var(--color-muted)]">Regular users</div>
                </div>
            </div>

            <button wire:click="openCreateModal"
                    class="os-card os-card-hover os-card-pad flex items-center gap-4 text-left">
                <span class="os-icon-tile">
                    <i class="fa-solid fa-plus"></i>
                </span>
                <div>
                    <div class="text-base font-medium text-[var(--color-ink)]">Add user</div>
                    <div class="text-sm text-[var(--color-muted)]">Create new account</div>
                </div>
            </button>
        </div>
    </div>

    <div class="p-6 border-b border-[var(--color-line)]">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label for="user-search" class="os-label">Search users</label>
                <div class="relative">
                    <input id="user-search" type="search" wire:model.live.debounce.300ms="search" maxlength="255"
                           placeholder="Search by username, email, or name..." class="os-input">
                </div>
            </div>

            <div>
                <label for="user-role-filter" class="os-label">Filter by role</label>
                <select id="user-role-filter" wire:model.live="roleFilter" class="os-input">
                    <option value="">All roles</option>
                    <option value="admin">Admin</option>
                    <option value="user">User</option>
                </select>
            </div>

            <div class="flex items-end justify-between gap-3">
                <div class="text-sm text-[var(--color-muted)]" aria-live="polite">
                    <span class="font-semibold text-[var(--color-ink)]">{{ $users->total() }}</span> user(s) found
                </div>
                @if($hasFilters)
                    <button type="button" wire:click="clearFilters" class="os-btn os-btn-ghost">
                        <i class="fa-solid fa-xmark text-xs"></i> Clear filters
                    </button>
                @endif
            </div>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full">
            <thead class="bg-[var(--color-surface-2)] border-b border-[var(--color-line)]">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-[var(--color-muted)] uppercase tracking-wider">User</th>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-[var(--color-muted)] uppercase tracking-wider">Email</th>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-[var(--color-muted)] uppercase tracking-wider">Role</th>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-[var(--color-muted)] uppercase tracking-wider">Created</th>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-[var(--color-muted)] uppercase tracking-wider">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[var(--color-line)]">
                @forelse($users as $user)
                    <tr wire:key="user-{{ $user->id }}" class="hover:bg-[var(--color-surface-2)] transition-colors">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center gap-3">
                                <div class="flex-shrink-0">
                                    <div class="h-10 w-10 rounded-full bg-[var(--color-surface-2)] border border-[var(--color-line)] flex items-center justify-center">
                                        <i class="fa-solid fa-user text-[var(--color-muted)]"></i>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex items-center gap-2 text-sm font-medium text-[var(--color-ink)]">
                                        {{ $user->username }}
                                        @unless($user->is_active)
                                            <span class="os-badge">Inactive</span>
                                        @endunless
                                        @if($minutesLocked[$user->id])
                                            <span class="os-badge" title="Too many wrong passwords or codes. Ends in {{ $minutesLocked[$user->id] }} minute(s).">
                                                <i class="fa-solid fa-lock"></i> Locked
                                            </span>
                                        @endif
                                    </div>
                                    @if($user->first_name || $user->last_name)
                                        <div class="text-sm text-[var(--color-muted)]">{{ trim($user->first_name . ' ' . $user->last_name) }}</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-[var(--color-ink-2)]">{{ $user->email }}</td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($user->role === 'admin')
                                <span class="os-badge os-badge-accent">
                                    <i class="fa-solid fa-shield-halved"></i>
                                    Admin
                                </span>
                            @else
                                <span class="os-badge">
                                    <i class="fa-solid fa-user"></i>
                                    User
                                </span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-[var(--color-muted)]">
                            {{ $user->created_at ? \Carbon\Carbon::parse($user->created_at)->format('M d, Y') : 'N/A' }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                            <div class="flex items-center gap-2">
                                @if($user->is(auth()->user()))
                                    <a href="{{ route('admin.profile.livewire') }}" class="os-btn os-btn-ghost px-2.5 py-1.5">
                                        <i class="fa-solid fa-user"></i>
                                        My profile
                                    </a>
                                @else
                                    <button wire:click="openEditModal({{ $user->id }})"
                                            wire:loading.attr="disabled"
                                            class="os-btn os-btn-ghost px-2.5 py-1.5 disabled:opacity-50 disabled:cursor-not-allowed">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                        Edit
                                    </button>
                                @endif
                                @if($minutesLocked[$user->id])
                                    <button wire:click="unlock({{ $user->id }})"
                                            wire:loading.attr="disabled"
                                            class="os-btn os-btn-ghost px-2.5 py-1.5 disabled:opacity-50 disabled:cursor-not-allowed">
                                        <i class="fa-solid fa-lock-open"></i>
                                        Unlock
                                    </button>
                                @endif
                                @if($user->two_factor_enabled && ! $user->is(auth()->user()))
                                    <button wire:click="resetTwoFactor({{ $user->id }})"
                                            wire:confirm="Turn off two-factor authentication for {{ $user->username }}? Do this only after you have checked who is asking."
                                            wire:loading.attr="disabled"
                                            class="os-btn os-btn-ghost px-2.5 py-1.5 disabled:opacity-50 disabled:cursor-not-allowed">
                                        <i class="fa-solid fa-mobile-screen"></i>
                                        Reset 2FA
                                    </button>
                                @endif
                                @unless($user->is(auth()->user()))
                                    <button wire:click="openDeleteModal({{ $user->id }})"
                                            wire:loading.attr="disabled"
                                            class="os-btn os-btn-ghost px-2.5 py-1.5 text-[var(--color-danger)] hover:text-[var(--color-danger)] disabled:opacity-50 disabled:cursor-not-allowed">
                                        <i class="fa-solid fa-trash"></i>
                                        Delete
                                    </button>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-16 text-center">
                            <div class="text-[var(--color-muted)]">
                                <span class="os-icon-tile os-icon-tile-ink mx-auto mb-4">
                                    <i class="fa-solid fa-users-slash"></i>
                                </span>
                                <p class="text-base font-medium text-[var(--color-ink)]">No users found</p>
                                <p class="text-sm">Try adjusting your search criteria</p>
                                @if($hasFilters)
                                    <button type="button" wire:click="clearFilters" class="mt-3 text-sm font-medium text-[var(--color-accent)]">Clear filters</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($users->hasPages())
        <div class="px-6 py-4 border-t border-[var(--color-line)]">
            {{ $users->links() }}
        </div>
    @endif

    @if($showCreateModal)
    <div class="fixed inset-0 bg-[var(--color-ink)]/50 z-50 flex items-center justify-center p-4" wire:click.self="closeModals">
        <div class="os-card w-full max-w-md relative shadow-[var(--shadow-lg)]">
            <!-- Loading Overlay -->
            <div wire:loading wire:target="createUser" class="absolute inset-0 bg-[var(--color-surface)]/90 flex items-center justify-center rounded-[var(--radius-lg)] z-10">
                <div class="flex items-center gap-2">
                    <x-spinner size="h-5 w-5" color="text-[var(--color-accent)]" />
                    <span class="text-sm text-[var(--color-muted)]">Creating user...</span>
                </div>
            </div>

            <div class="os-card-pad">
                <div class="flex items-center justify-between mb-5">
                    <h3 class="text-lg font-semibold tracking-tight">Create new user</h3>
                    <button wire:click="closeModals" class="text-[var(--color-faint)] hover:text-[var(--color-ink-2)] transition-colors">
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>

                <form wire:submit.prevent="createUser" class="space-y-4" novalidate>
                    <div>
                        <label class="os-label" for="create-username">Username</label>
                        <input id="create-username" type="text" wire:model="username" required minlength="3" maxlength="{{ \App\Livewire\Admin\UsersComponent::USERNAME_MAX }}" autocomplete="off" autocapitalize="none" spellcheck="false" class="os-input">
                        @error('username') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="os-label" for="create-email">Email</label>
                        <input id="create-email" type="email" wire:model="email" required maxlength="{{ \App\Livewire\Admin\UsersComponent::EMAIL_MAX }}" autocomplete="off" class="os-input">
                        @error('email') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="os-label" for="create-first-name">First name</label>
                            <input id="create-first-name" type="text" wire:model="first_name" maxlength="{{ \App\Livewire\Admin\UsersComponent::NAME_MAX }}" class="os-input">
                            @error('first_name') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="os-label" for="create-last-name">Last name</label>
                            <input id="create-last-name" type="text" wire:model="last_name" maxlength="{{ \App\Livewire\Admin\UsersComponent::NAME_MAX }}" class="os-input">
                            @error('last_name') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="os-label" for="create-role">Role</label>
                        <select id="create-role" wire:model="role" class="os-input">
                            <option value="user">User</option>
                            <option value="admin">Admin</option>
                        </select>
                        @error('role') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                    </div>

                    <div x-data="{ show: false }">
                        <label class="os-label" for="create-password">Password</label>
                        <div class="relative">
                            <input id="create-password" :type="show ? 'text' : 'password'" type="password" wire:model="password" required minlength="8" maxlength="{{ \App\Livewire\Admin\UsersComponent::PASSWORD_MAX }}" autocomplete="new-password" class="os-input pr-11">
                            <button type="button" @click="show = !show" class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-[var(--color-faint)] hover:text-[var(--color-ink-2)]"
                                    :aria-label="show ? 'Hide password' : 'Show password'" aria-label="Show password">
                                <i class="fa-regular" :class="show ? 'fa-eye-slash' : 'fa-eye'"></i>
                            </button>
                        </div>
                        <p class="mt-1 text-xs text-[var(--color-muted)]">At least 8 characters with upper- and lowercase letters, a number and a symbol. Common words and names are refused, also with a few characters added.</p>
                        @error('password') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                    </div>

                    <div x-data="{ show: false }">
                        <label class="os-label" for="create-password-confirm">Confirm password</label>
                        <div class="relative">
                            <input id="create-password-confirm" :type="show ? 'text' : 'password'" type="password" wire:model="password_confirmation" required minlength="8" maxlength="{{ \App\Livewire\Admin\UsersComponent::PASSWORD_MAX }}" autocomplete="new-password" class="os-input pr-11">
                            <button type="button" @click="show = !show" class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-[var(--color-faint)] hover:text-[var(--color-ink-2)]"
                                    :aria-label="show ? 'Hide password' : 'Show password'" aria-label="Show password">
                                <i class="fa-regular" :class="show ? 'fa-eye-slash' : 'fa-eye'"></i>
                            </button>
                        </div>
                        @error('password_confirmation') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                    </div>

                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" wire:click="closeModals"
                                wire:loading.attr="disabled"
                                class="os-btn os-btn-secondary disabled:opacity-50">
                            Cancel
                        </button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="createUser"
                                class="os-btn os-btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
                            Create user
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    @if($showEditModal)
        <div class="fixed inset-0 bg-[var(--color-ink)]/50 overflow-y-auto h-full w-full z-50 p-4" wire:click.self="closeModals">
            <div class="os-card w-full max-w-md mx-auto mt-20 relative shadow-[var(--shadow-lg)]">
                <!-- Loading Overlay -->
                <div wire:loading wire:target="updateUser" class="absolute inset-0 bg-[var(--color-surface)]/90 flex items-center justify-center rounded-[var(--radius-lg)] z-10">
                    <div class="flex items-center gap-2">
                        <x-spinner size="h-5 w-5" color="text-[var(--color-accent)]" />
                        <span class="text-sm text-[var(--color-muted)]">Updating user...</span>
                    </div>
                </div>

                <div class="os-card-pad">
                    <div class="flex items-center justify-between mb-5">
                        <h3 class="text-lg font-semibold tracking-tight">Edit user</h3>
                        <button wire:click="closeModals" class="text-[var(--color-faint)] hover:text-[var(--color-ink-2)] transition-colors">
                            <i class="fa-solid fa-xmark text-lg"></i>
                        </button>
                    </div>

                    <form wire:submit.prevent="updateUser" class="space-y-4" novalidate>
                        <div>
                            <label class="os-label" for="edit-username">Username</label>
                            <input id="edit-username" type="text" wire:model="username" required maxlength="{{ \App\Livewire\Admin\UsersComponent::USERNAME_MAX }}" autocomplete="off" autocapitalize="none" spellcheck="false" class="os-input">
                            @error('username') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="os-label" for="edit-email">Email</label>
                            <input id="edit-email" type="email" wire:model="email" required maxlength="{{ \App\Livewire\Admin\UsersComponent::EMAIL_MAX }}" autocomplete="off" class="os-input">
                            @error('email') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="os-label" for="edit-first-name">First name</label>
                                <input id="edit-first-name" type="text" wire:model="first_name" maxlength="{{ \App\Livewire\Admin\UsersComponent::NAME_MAX }}" class="os-input">
                                @error('first_name') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="os-label" for="edit-last-name">Last name</label>
                                <input id="edit-last-name" type="text" wire:model="last_name" maxlength="{{ \App\Livewire\Admin\UsersComponent::NAME_MAX }}" class="os-input">
                                @error('last_name') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div>
                            <label class="os-label" for="edit-role">Role</label>
                            <select id="edit-role" wire:model="role" class="os-input">
                                <option value="user">User</option>
                                <option value="admin">Admin</option>
                            </select>
                            @error('role') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="flex items-center gap-2.5 text-sm text-[var(--color-ink-2)]" for="edit-active">
                                <input id="edit-active" type="checkbox" wire:model="isActive"
                                       class="h-4 w-4 rounded border-[var(--color-line-strong)] text-[var(--color-accent)] focus:ring-[var(--color-accent)]">
                                Active
                            </label>
                            <p class="mt-1 text-xs text-[var(--color-muted)]">An inactive account cannot sign in here or, through One System, anywhere else. It is signed out of One System at once.</p>
                            @if ($registeredItself)
                                <p class="os-alert os-alert-warning mt-2 text-xs">This person registered here without an invitation. Nobody has checked the name or the address, and applications will trust both. Make sure that they belong to this person before you switch the account on.</p>
                            @endif
                            @error('isActive') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                        </div>

                        <div x-data="{ show: false }">
                        <label class="os-label" for="edit-password">New password (leave blank to keep current)</label>
                        <div class="relative">
                            <input id="edit-password" :type="show ? 'text' : 'password'" type="password" wire:model="password"  maxlength="{{ \App\Livewire\Admin\UsersComponent::PASSWORD_MAX }}" autocomplete="new-password" class="os-input pr-11">
                            <button type="button" @click="show = !show" class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-[var(--color-faint)] hover:text-[var(--color-ink-2)]"
                                    :aria-label="show ? 'Hide password' : 'Show password'" aria-label="Show password">
                                <i class="fa-regular" :class="show ? 'fa-eye-slash' : 'fa-eye'"></i>
                            </button>
                        </div>
                        <p class="mt-1 text-xs text-[var(--color-muted)]">At least 8 characters with upper- and lowercase letters, a number and a symbol. Common words and names are refused, also with a few characters added.</p>
                            @error('password') <span class="mt-1 block text-xs text-[var(--color-danger)]">{{ $message }}</span> @enderror
                        </div>

                        <div x-data="{ show: false }">
                        <label class="os-label" for="edit-password-confirm">Confirm new password</label>
                        <div class="relative">
                            <input id="edit-password-confirm" :type="show ? 'text' : 'password'" type="password" wire:model="password_confirmation"  maxlength="{{ \App\Livewire\Admin\UsersComponent::PASSWORD_MAX }}" autocomplete="new-password" class="os-input pr-11">
                            <button type="button" @click="show = !show" class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-[var(--color-faint)] hover:text-[var(--color-ink-2)]"
                                    :aria-label="show ? 'Hide password' : 'Show password'" aria-label="Show password">
                                <i class="fa-regular" :class="show ? 'fa-eye-slash' : 'fa-eye'"></i>
                            </button>
                        </div>
                        </div>

                        <div class="flex justify-end gap-3 pt-2">
                            <button type="button" wire:click="closeModals" class="os-btn os-btn-secondary">
                                Cancel
                            </button>
                            <button type="submit" wire:loading.attr="disabled" wire:target="updateUser" class="os-btn os-btn-primary disabled:opacity-50">
                                Update user
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    @if($showDeleteModal)
        <div class="fixed inset-0 bg-[var(--color-ink)]/50 overflow-y-auto h-full w-full z-50 p-4" wire:click.self="closeModals">
            <div class="os-card w-full max-w-md mx-auto mt-20 relative shadow-[var(--shadow-lg)]">
                <!-- Loading Overlay -->
                <div wire:loading wire:target="deleteUser" class="absolute inset-0 bg-[var(--color-surface)]/90 flex items-center justify-center rounded-[var(--radius-lg)] z-10">
                    <div class="flex items-center gap-2">
                        <x-spinner size="h-5 w-5" color="text-[var(--color-danger)]" />
                        <span class="text-sm text-[var(--color-muted)]">Deleting user...</span>
                    </div>
                </div>

                <div class="os-card-pad text-center">
                    <span class="os-icon-tile mx-auto mb-4 bg-[var(--color-danger-soft)] text-[var(--color-danger)] border-[#fecaca]">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </span>
                    <h3 class="text-lg font-semibold tracking-tight mb-2">Delete user</h3>
                    <p class="text-sm text-[var(--color-muted)] mb-2">Delete <strong class="text-[var(--color-ink)]">{{ $username }}</strong> ({{ $email }})?</p>
                    <p class="text-sm text-[var(--color-muted)] mb-6">Their linked systems and sessions are removed. This action cannot be undone.</p>
                    <div class="flex justify-center gap-3">
                        <button wire:click="closeModals"
                                wire:loading.attr="disabled"
                                class="os-btn os-btn-secondary disabled:opacity-50">
                            Cancel
                        </button>
                        <button wire:click="deleteUser"
                                wire:loading.attr="disabled"
                                wire:target="deleteUser"
                                class="os-btn os-btn-primary bg-[var(--color-danger)] hover:bg-[#991b1b] disabled:opacity-50 disabled:cursor-not-allowed">
                            Delete user
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
