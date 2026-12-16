{{-- « À accorder » : les dépenses qui attendent la réponse de la personne connectée. Rien quand c'est vide. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('finance::finance.approvals.'.$key, $replace);
@endphp
<div>
    @if ($items->isNotEmpty() || $done !== '')
        <section class="grid gap-3 rounded-md border border-warning/40 bg-warning-soft/40 p-4 sm:p-5" aria-labelledby="approvals-title">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="approvals-title" class="flex items-center gap-2 text-[19px] font-extrabold">
                    <x-ui.icon name="stamp" :size="19" />{{ $t('title') }}
                    @if ($items->isNotEmpty())<span class="rounded-full bg-warning px-2 text-[13px] font-extrabold text-ink-inverse tabular-nums">{{ $items->count() }}</span>@endif
                </h2>
                @if ($done !== '')<p role="status" class="text-[14px] font-semibold text-success">{{ $done }}</p>@endif
            </div>
            @if ($items->isEmpty())
                <p class="text-[14px] text-ink-muted">{{ $t('empty') }}</p>
            @endif
            @if ($error !== '')
                <p role="alert" class="flex items-center gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
            @endif
            <ul class="grid gap-3">
                @foreach ($items as $item)
                    @php
                        $isRequest = $item instanceof \App\Modules\Finance\Models\ExpenseRequest;
                        $subject = $isRequest ? 'request' : 'expense';
                        $key = $subject.':'.$item->public_id;
                        $level = $isRequest ? $item->level : $item->approval_level;
                        $receipt = $item->photo_path !== null ? route('finance.expense_receipt', $item->public_id) : null;
                    @endphp
                    <li wire:key="ap-{{ $key }}" class="grid gap-2 rounded-sm border border-line bg-surface p-3">
                        <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="break-words font-bold">{{ $item->label }}@if ($item->payee)<span class="font-semibold text-ink-muted"> · {{ $item->payee }}</span>@endif</p>
                                <p class="text-[13px] text-ink-muted">
                                    {{ $item->category?->path() }} · {{ $item->account?->title() }}@if ($consolidated) · {{ $branches[$item->branch_id] ?? '' }}@endif
                                </p>
                                <p class="text-[13px] text-ink-muted">{{ $isRequest ? $t('asked_by', ['name' => $people[$item->created_by] ?? '']) : $t('paid_by', ['name' => $people[$item->created_by] ?? '']) }} · {{ $item->created_at->locale($locale)->diffForHumans() }}</p>
                                <p class="mt-1 text-[13px] font-bold text-warning">{{ $isRequest ? $t('before_'.$level->value) : $t('after_'.$level->value) }}</p>
                                @if ($item->note)<p class="text-[13px] text-ink-muted">« {{ $item->note }} »</p>@endif
                            </div>
                            <p class="order-first shrink-0 text-[17px] font-extrabold tabular-nums sm:order-none">{{ $item->amount()->format($locale) }}</p>
                        </div>
                        @if ($refusing === $key)
                            <div class="grid gap-2">
                                <label for="why-{{ $item->public_id }}" class="text-[13px] font-semibold">{{ $isRequest ? $t('why_optional') : $t('why') }}</label>
                                <input id="why-{{ $item->public_id }}" type="text" wire:model="why" maxlength="255" class="h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[16px] focus:border-ink focus:outline-none">
                                <div class="flex flex-wrap gap-2">
                                    <x-ui.button variant="danger" wire:click="answer('{{ $subject }}', '{{ $item->public_id }}', false)" class="h-10">{{ $t('refuse_go') }}</x-ui.button>
                                    <x-ui.button variant="ghost" wire:click="$set('refusing', '')" class="h-10">{{ __('finance::finance.cancel') }}</x-ui.button>
                                </div>
                            </div>
                        @else
                            <div class="flex flex-wrap items-center gap-2">
                                <x-ui.button wire:click="answer('{{ $subject }}', '{{ $item->public_id }}', true)" class="h-10"><x-ui.icon name="check" :size="16" />{{ $isRequest ? $t('grant') : $t('validate') }}</x-ui.button>
                                <x-ui.button variant="secondary" wire:click="startRefuse('{{ $key }}')" class="h-10">{{ $t('refuse') }}</x-ui.button>
                                @if ($receipt !== null)
                                    <a href="{{ $receipt }}" target="_blank" rel="noopener" class="inline-flex min-h-10 items-center gap-1 px-1 text-[14px] font-bold text-brand-ink hover:underline"><x-ui.icon name="paperclip" :size="14" />{{ __('finance::finance.expenses.receipt') }}</a>
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
