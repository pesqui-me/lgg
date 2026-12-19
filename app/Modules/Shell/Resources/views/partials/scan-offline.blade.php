{{-- Poste d'accueil sans internet : bandeau « hors ligne » (le scan continue avec la liste du jour,
     passages en attente) puis « de retour en ligne » avec ce qui est parti. Dessiné par Alpine
     à partir des évènements de resources/js/desk-offline.js. --}}
<div x-cloak x-show="net.off || net.summary" class="mb-3 overflow-hidden rounded-md border"
     x-bind:class="net.off ? 'border-warning bg-warning-soft' : 'border-success bg-success-soft'" role="status" aria-live="polite">
    <div class="flex items-start gap-3 p-4 sm:px-6">
        <span class="mt-0.5" x-bind:class="net.off ? 'text-warning' : 'text-success'">
            <span x-show="net.off"><x-ui.icon name="wifi-off" :size="22" /></span>
            <span x-show="! net.off"><x-ui.icon name="circle-check" :size="22" /></span>
        </span>
        <div class="min-w-0 flex-1">
            <template x-if="net.off">
                <div>
                    <p class="font-extrabold text-warning" x-text="fill(@js(__('shell::shell.scan.offline.title')), { time: hhmm(net.since) })"></p>
                    <p class="text-sm" x-text="net.listAt ? fill(@js(__('shell::shell.scan.offline.line')), { time: hhmm(net.listAt), count: net.pending }) : fill(@js(__('shell::shell.scan.offline.no_list')), { count: net.pending })"></p>
                    <p class="mt-1 text-[13px] text-ink-muted">{{ __('shell::shell.scan.offline.sales') }}</p>
                </div>
            </template>
            <template x-if="! net.off && net.summary">
                <div>
                    <p class="font-extrabold text-success" x-text="fill(@js(__('shell::shell.scan.offline.back_title')), { time: hhmm(net.summary.at) })"></p>
                    <p class="text-sm" x-text="fill(@js(__('shell::shell.scan.offline.back_line')), { sent: net.summary.sent, counted: net.summary.counted, check: net.summary.check })"></p>
                </div>
            </template>
        </div>
        <button type="button" x-show="! net.off" x-on:click="window.ngDesk.dismiss()" class="ng-press flex size-9 items-center justify-center rounded-sm opacity-70 hover:opacity-100">
            <span class="sr-only">{{ __('shell::shell.scan.close') }}</span><x-ui.icon name="x" :size="18" />
        </button>
    </div>
    <template x-if="(net.off ? net.rows : (net.summary ? net.summary.rows : [])).length > 0">
        <div class="border-t border-black/10 bg-surface px-4 py-2 sm:px-6">
            <p class="py-1 text-[12px] font-bold uppercase tracking-wide text-ink-muted">{{ __('shell::shell.scan.offline.rows') }}</p>
            <ul class="divide-y divide-line">
                <template x-for="row in (net.off ? net.rows : net.summary.rows)" x-bind:key="row.id">
                    <li class="flex items-center gap-3 py-2 text-sm">
                        <span class="w-12 shrink-0 tabular-nums text-ink-muted" x-text="hhmm(row.at)"></span>
                        <span class="min-w-0 flex-1"><span class="font-bold" x-text="row.name"></span> <span class="text-ink-muted" x-text="row.line"></span></span>
                        <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-bold"
                              x-bind:class="net.off ? 'bg-surface-sunken text-ink-muted' : (row.state === 'check' ? 'bg-danger-soft text-danger' : 'bg-success-soft text-success')"
                              x-text="net.off ? @js(__('shell::shell.scan.offline.queued')) : (row.state === 'check' ? @js(__('shell::shell.scan.offline.check')) : @js(__('shell::shell.scan.offline.sent')))"></span>
                    </li>
                </template>
            </ul>
        </div>
    </template>
</div>
