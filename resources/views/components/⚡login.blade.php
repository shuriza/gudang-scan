<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::guest')] class extends Component
{
    public string $pin = '';

    public ?string $error = null;

    public function login(): void
    {
        $this->validate([
            'pin' => ['required', 'string', 'digits_between:4,8'],
        ], attributes: ['pin' => 'PIN']);

        $this->error = null;

        $user = User::query()
            ->whereNotNull('pin')
            ->get()
            ->first(fn (User $candidate): bool => Hash::check($this->pin, $candidate->pin));

        if (! $user) {
            $this->error = 'PIN tidak dikenali.';

            return;
        }

        Auth::login($user, remember: true);

        $this->redirect(route('dashboard'), navigate: true);
    }
};
?>

<div class="space-y-4">
    <form wire:submit="login" class="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <label class="block">
            <span class="text-xs font-medium text-slate-600">PIN operator</span>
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

    @if (\App\Models\User::query()->whereNotNull('pin')->doesntExist())
        <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
            Belum ada operator. Minta admin menjalankan <code>php artisan db:seed</code> atau membuat operator di menu Setelan.
        </p>
    @endif
</div>
