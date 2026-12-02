@php
    $canExport = $customer === null && Gate::allows('exportPdf', \App\Models\Issue::class);
@endphp

<x-stellaris.livewire.table.wrapper :heading="$customer === null ? 'Případy' : 'Případy zákazníka'">
    <x-slot name="actions">
        @include('livewire.issues.partials.issues-table-actions')
    </x-slot>
    <x-slot name="filters">
        @include('livewire.issues.partials.issues-table-filters')
    </x-slot>
    @if ($canExport)
        <div class="my-4 flex flex-wrap items-center gap-2">
            <flux:button size="sm" icon="arrow-down-tray" wire:click="downloadOpenIssues">
                Stáhnout otevřené
            </flux:button>
            <flux:button size="sm" icon="arrow-down-tray" wire:click="downloadFilteredIssues" :disabled="$this->issues->isEmpty()">
                Stáhnout filtrované
            </flux:button>
            <flux:button size="sm" icon="arrow-down-tray" wire:click="downloadSelectedIssues" :disabled="$selectedIssues === []">
                Stáhnout vybrané
            </flux:button>
            <flux:button size="sm" wire:click="toggleAllIssues">
                Vybrat / zrušit vše
            </flux:button>
            <flux:text size="sm">Vybráno: {{ count($selectedIssues) }}</flux:text>
        </div>
    @endif
    <flux:pagination :paginator="$this->issues" />
    <flux:table :paginate="$this->issues">
        <flux:table.columns>
            @if ($canExport)
                <flux:table.column>
                    <span class="sr-only">Výběr</span>
                </flux:table.column>
            @endif
            <flux:table.column sortable :sorted="$sortBy === 'id'" :direction="$sortDirection" wire:click="sort('id')">
                ID
            </flux:table.column>
            <flux:table.column>
                {{ $customer === null ? 'Zákazník' : 'Vytvořeno' }}
            </flux:table.column>
            <flux:table.column>
                Status
            </flux:table.column>
            <flux:table.column>
                Akce
            </flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->issues as $issue)
                <flux:table.row :key="$issue->id">
                    @if ($canExport)
                        <flux:table.cell>
                            <input
                                type="checkbox"
                                class="size-4 cursor-pointer accent-current"
                                aria-label="Vybrat případ #{{ $issue->id }}"
                                @checked(isset($selectedIssues[$issue->id]))
                                x-bind:checked="$wire.selectedIssues[{{ $issue->id }}] === true"
                                wire:click="toggleIssueSelection({{ $issue->id }})"
                            />
                        </flux:table.cell>
                    @endif
                    <flux:table.cell>
                        @can('view', $issue)
                            <flux:link :href="route('issues.show', $issue)">
                                Případ #{{ $issue->id }}
                            </flux:link>
                        @else
                            Případ #{{ $issue->id }}
                        @endcan
                    </flux:table.cell>
                    <flux:table.cell>
                        {{ $customer === null ? ($issue->user?->name ?? '—') : ($issue->created_at?->format('d-m-Y H:i') ?? '—') }}
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="$issue->status->colour()" size="sm">
                            {{ $issue->status->label() }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        @canany(['view', 'update', 'delete'], $issue)
                            @include('livewire.issues.partials.issues-table-dropdown-actions')
                        @endcanany
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell :colspan="$canExport ? 5 : 4">
                        Žádné případy.
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</x-stellaris.livewire.table.wrapper>
