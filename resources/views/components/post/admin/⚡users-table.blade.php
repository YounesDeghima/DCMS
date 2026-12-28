<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public const ROLES = ['admin', 'dentist', 'receptionist', 'guest','patient'];

    // Runs on every request, including Livewire updates
    public function boot(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);
    }

    #[Computed]
    public function users()
    {
        return User::orderBy('Last_name')->get();
    }

    public function updateRole(int $userId, string $role): void
    {
        abort_unless(in_array($role, self::ROLES, true), 422);
        abort_if($userId === Auth::id(), 403);
        // no changing your own role

        $user = User::findOrFail($userId);
        $user->role = $role;
        $user->save();

        unset($this->users);
        session()->flash('role-status', "{$user->last_name} is now {$role}.");
    }
};
?>

<div x-data="{ role: 'all', search: '' }"
     class="rounded-2xl border border-gray-200 bg-white p-5 lg:p-6 dark:border-gray-800 dark:bg-white/3">

    <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap gap-2">
            @foreach (['all', ...$this::ROLES] as $option)
                <button type="button"
                        @click="role = '{{ $option }}'"
                        :aria-pressed="role === '{{ $option }}'"
                        :class="role === '{{ $option }}'
                            ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900'
                            : 'text-gray-600 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-white/5'"
                        class="rounded-lg px-3 py-1.5 text-sm font-medium">
                    {{ ucfirst($option) }}
                    ({{ $option === 'all' ? $this->users->count() : $this->users->filter(fn ($u) => ($u->role ?? 'guest') === $option)->count() }})
                </button>
            @endforeach
        </div>

        <input type="search" x-model="search" placeholder="Search name or email" aria-label="Search users"
               class="rounded-lg border border-gray-200 bg-transparent px-3 py-2 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90">
    </div>

    @if (session('role-status'))
        <p role="status" class="mb-3 text-sm text-green-600">{{ session('role-status') }}</p>
    @endif

    <div class="overflow-x-auto">
        <table class="min-w-full">
            <thead class="border-b border-gray-100 dark:border-white/5">
            <tr class="text-start text-xs font-medium text-gray-500 dark:text-gray-400">
                <th class="px-4 py-3 text-start">Last Name</th>
                <th class="px-4 py-3 text-start">First Name</th>
                <th class="px-4 py-3 text-start">Email</th>
                <th class="px-4 py-3 text-start">Role</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-sm dark:divide-white/5">
            @foreach ($this->users as $user)
                @php($current = $user->role ?? 'guest')
                {{-- role is in the key so Alpine re-reads the row after a change --}}
                <tr wire:key="user-{{ $user->id }}-{{ $current }}"
                    x-show="(role === 'all' || role === @js($current))
                            && @js(mb_strtolower($user->last_name . ' ' . $user->email)).includes(search.trim().toLowerCase())">
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90">
                        <span class="me-2 inline-block size-2 rounded-full"
                              :class="$store.online.ids.includes({{ $user->id }}) ? 'bg-green-500' : 'bg-gray-300'"></span>
                        <a class="text-brand-500 hover:underline" href="{{ route('users.show', $user) }}">{{ $user->name }} {{ $user->last_name }}</a></td>
                    <td class="px-4 py-3 font-medium"><a class="text-brand-500 hover:underline" href="{{ route('users.show', $user) }}">{{ $user->first_name }}</a></td>
                    <td class="px-4 py-3 text-gray-500 dark:text-gray-400">{{ $user->email }}</td>
                    <td class="px-4 py-3">
                        @if ($user->id === auth()->id() || $user->id === 1)
                            <span class="inline-block w-36 px-3 py-1.5 text-gray-500 dark:text-gray-400">{{ ucfirst($current) }}</span>
                        @else
                            <div class="relative w-36">
                                <select wire:change="updateRole({{ $user->id }}, $event.target.value)"
                                        wire:loading.attr="disabled"
                                        aria-label="Role for {{ $user->last_name }}"
                                        class="w-full cursor-pointer appearance-none rounded-lg border border-gray-200 bg-white bg-none py-1.5 ps-3 pe-9 text-sm text-gray-800 shadow-sm transition hover:border-gray-300 focus:border-brand-500 focus:ring-3 focus:ring-brand-500/20 focus:outline-none disabled:cursor-wait disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:hover:border-gray-600">
                                    @foreach ($this::ROLES as $option)
                                        <option value="{{ $option }}" @selected($current === $option)>{{ ucfirst($option) }}</option>
                                    @endforeach
                                </select>
                                <svg class="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-gray-400"
                                     viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path d="M5 7.5l5 5 5-5" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
