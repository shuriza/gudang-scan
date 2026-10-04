<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::guest')] class extends Component
{
    public ?int $operatorId = null;

    public string $pin = '';

    public ?string $error = null;

    public function selectOperator(int $operatorId): void
    {
        $this->operatorId = $operatorId;
        $this->pin = '';
        $this->error = null;
        $this->resetValidation();
    }

    public function back(): void
    {
        $this->reset('operatorId', 'pin', 'error');
        $this->resetValidation();
    }

    public function login(): void
    {
        $this->validate([
            'operatorId' => ['required', 'integer'],
            'pin' => ['required', 'string', 'digits_between:4,8'],
        ], attributes: ['operatorId' => 'operator', 'pin' => 'PIN']);

        $this->error = null;

        $user = User::query()->whereNotNull('pin')->find($this->operatorId);

        if (! $user || ! Hash::check($this->pin, $user->pin)) {
            $this->error = 'PIN salah.';

            return;
        }

        Auth::login($user, remember: true);

        $this->redirect(route('dashboard'), navigate: true);
    }

    public function with(): array
    {
        return [
            'operators' => User::query()->whereNotNull('pin')->orderBy('name')->get(['id', 'name', 'role']),
        ];
    }
};
?>

<div class="space-y-4">
    @if ($operatorId === null)
        <div class="space-y-2 rounded-xl bg-white p-4 shadow-sm">
            <p class="text-sm font-semibold text-slate-900">Pilih operator</p>
            @forelse ($operators as $operator)
                <button type="button" wire:key="login-operator-{{ $operator->id }}" wire:click="selectOperator({{ $operator->id }})"
                        class="flex w-full items-center justify-between gap-2 rounded-lg bg-slate-50 p-3 text-left active:bg-slate-100">
                    <span class="truncate text-sm font-medium text-slate-900">{{ $operator->name }}</span>
                    <span class="shrink-0 text-xs uppercase text-slate-400">{{ $operator->role }}</span>
                </button>
            @empty
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                    Belum ada operator. Minta admin menjalankan <code>php artisan db:seed</code> atau membuat operator di menu Setelan.
                </p>
            @endforelse
        </div>
    @else
        <form wire:submit="login" class="space-y-3 rounded-xl bg-white p-4 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <span class="truncate text-sm font-medium text-slate-900">
                    {{ $operators->firstWhere('id', $operatorId)?->name }}
                </span>
                <button type="button" wire:click="back" class="shrink-0 text-xs font-medium text-slate-500 underline underline-offset-2">Ganti operator</button>
            </div>

            <label class="block">
                <span class="text-xs font-medium text-slate-600">PIN</span>
                <input type="password" wire:model="pin" inputmode="numeric" autocomplete="off" autofocus
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-3 text-center text-2xl tracking-[0.4em] tabular-nums focus:border-slate-900 focus:outline-none">
                @error('pin') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
            </label>

            @if ($error)
                <p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $error }}</p>
            @endif

            <button type="submit" class="w-full rounded-lg bg-slate-900 py-3 text-sm font-semibold text-white active:bg-slate-700">
                Masuk
            </button>
        </form>
    @endif
</div>
