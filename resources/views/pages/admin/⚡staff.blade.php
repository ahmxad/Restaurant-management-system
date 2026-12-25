<?php

use App\Actions\SaveStaffAccount;
use App\Concerns\NormalizesInput;
use App\Enums\Role;
use App\Models\Attendance;
use App\Models\RestaurantSettings;
use App\Models\User;
use Flux\Flux;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Staff')] class extends Component {
    use NormalizesInput, WithPagination;

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $role = '';

    public bool $is_active = true;

    public function boot(): void
    {
        $this->authorize('manage-staff');
    }

    public function create(): void
    {
        $this->resetExcept('paginators');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $user = User::query()->findOrFail($id);

        $this->create();
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->phone = (string) $user->phone;
        $this->role = $user->role->value ?? '';
        $this->is_active = $user->is_active;
    }

    public function save(SaveStaffAccount $saveStaff, #[CurrentUser] User $owner): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'regex:'.RestaurantSettings::PHONE_PATTERN],
            'role' => ['required', Rule::enum(Role::class)],
            'is_active' => ['boolean'],
        ], ['phone.regex' => 'Enter a phone number such as 0300 0000000.', 'role.required' => 'Choose a role.']);
        $role = Role::from($data['role']);

        if ($this->editingId === null) {
            $user = $saveStaff->create($data['name'], $data['email'], $data['phone'], $role);
            $message = "{$user->name} can sign in after choosing a password from the email.";
        } else {
            $user = $saveStaff->update(User::query()->findOrFail($this->editingId), $data['name'], $data['phone'], $role, $data['is_active'], $owner);
            $message = "{$user->name} saved.";
        }

        $this->showForm = false;
        Flux::toast(variant: 'success', text: $message);
    }

    public function sendPasswordLink(int $id, SaveStaffAccount $saveStaff): void
    {
        $user = User::query()->findOrFail($id);

        $saveStaff->sendPasswordLink($user)
            ? Flux::toast(variant: 'success', text: "A password link is on its way to {$user->name}.")
            : Flux::toast(variant: 'danger', text: 'A link was sent less than a minute ago.');
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function staff(): LengthAwarePaginator
    {
        return User::query()->orderByDesc('is_active')->orderBy('name')->orderBy('id')->paginate(25);
    }

    /**
     * The people who are at work now, by user ID.
     *
     * @return Collection<int|string, Attendance>
     */
    #[Computed]
    public function atWork(): Collection
    {
        return Attendance::query()->whereNull('ended_at')->whereNotNull('user_id')->get()->keyBy('user_id');
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Staff" description="Who can sign in, and what each person can do.">
        <div class="flex flex-wrap gap-3">
            <flux:button icon="clock" :href="route('admin.attendance')" wire:navigate>Attendance</flux:button>
            <flux:button variant="primary" icon="plus" wire:click="create">Add person</flux:button>
        </div>
    </x-admin.heading>

    <flux:table :paginate="$this->staff">
        <flux:table.columns>
            <flux:table.column>Name</flux:table.column>
            <flux:table.column>Role</flux:table.column>
            <flux:table.column>Contact</flux:table.column>
            <flux:table.column>At work</flux:table.column>
            <flux:table.column align="end">Actions</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($this->staff as $person)
                <flux:table.row wire:key="person-{{ $person->id }}">
                    <flux:table.cell variant="strong">
                        {{ $person->name }}
                        @if (! $person->is_active)
                            <flux:badge size="sm" color="red" class="ms-2">Switched off</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $person->role?->label() ?? 'None' }}</flux:table.cell>
                    <flux:table.cell>{{ $person->email }}{{ $person->phone ? ', '.$person->phone : '' }}</flux:table.cell>
                    <flux:table.cell>{{ $this->atWork->has($person->id) ? 'Since '.$restaurant->formatDateTime($this->atWork[$person->id]->started_at) : 'No' }}</flux:table.cell>
                    <flux:table.cell align="end">
                        <div class="flex justify-end gap-2">
                            @if ($person->is_active)
                                <flux:button size="sm" variant="ghost" icon="key" wire:click="sendPasswordLink({{ $person->id }})" wire:confirm="Email {{ $person->name }} a link to choose a new password?" aria-label="Send a password link to {{ $person->name }}" />
                            @endif
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $person->id }})" aria-label="Edit {{ $person->name }}" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model.live="showForm" variant="flyout" class="w-full md:w-lg">
        @if ($showForm)
            <form wire:submit="save" class="grid gap-6">
                <flux:heading size="lg">{{ $editingId ? 'Edit '.$name : 'Add person' }}</flux:heading>
                <flux:input wire:model="name" label="Name" maxlength="255" required />
                <flux:input wire:model="email" type="email" label="Email" maxlength="255" :readonly="$editingId !== null" :description="$editingId ? 'Only the person can change it, on their profile page.' : 'They get a link to choose a password.'" required />
                <flux:input wire:model="phone" type="tel" label="Phone (optional)" maxlength="21" />
                <flux:select wire:model="role" label="Role">
                    <flux:select.option value="">Choose</flux:select.option>
                    @foreach (Role::cases() as $option)
                        <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                @if ($editingId)
                    <flux:switch wire:model="is_active" align="left" label="Can sign in" />
                @endif
                <flux:button type="submit" variant="primary">Save</flux:button>
            </form>
        @endif
    </flux:modal>
</section>
