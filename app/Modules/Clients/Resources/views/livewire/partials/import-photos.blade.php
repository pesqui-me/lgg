{{-- Photos en lot : chaque fichier porte le code du client (nouveau ou ancien). Réduites dans le navigateur, envoyées 3 par 3. --}}
@php($p = fn (string $key, array $replace = []): string => __('clients::clients.import.photos.'.$key, $replace))
{{-- Le singulier et le pluriel partent tous les deux : le compte n'est connu que dans le navigateur. --}}
@php($n = fn (string $key): array => [trans_choice('clients::clients.import.photos.'.$key, 1), trans_choice('clients::clients.import.photos.'.$key, 2, ['count' => ':count'])])
<section aria-labelledby="imp-photos" class="grid gap-4 rounded-md border border-line bg-surface p-4 sm:p-6"
         x-data="ngImportPhotos({ url: @js(route('settings.clients-import.photo')), csrf: @js(csrf_token()) })">
    <div class="flex items-start gap-3">
        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-surface-sunken"><x-ui.icon name="images" :size="22" /></span>
        <div class="grid gap-1">
            <h2 id="imp-photos" class="text-xl font-bold leading-tight">{{ $p('title') }}</h2>
            <p class="max-w-[62ch] text-[15px] text-ink-muted">{{ $p('intro') }}</p>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-3" x-show="!busy">
        <input type="file" x-ref="photos" multiple accept="image/jpeg,image/png,image/webp" class="sr-only" x-on:change="start($event.target.files); $event.target.value = ''">
        <x-ui.button variant="dark" x-on:click="pick()"><x-ui.icon name="upload" :size="18" />{{ $p('pick') }}</x-ui.button>
        <label class="inline-flex min-h-11 items-center gap-2.5 text-[15px] font-medium">
            <input type="checkbox" x-model="replace" class="size-5 accent-[var(--color-ink)]">{{ $p('replace') }}
        </label>
    </div>

    <template x-if="total > 0">
        <div class="grid gap-3" role="status" aria-live="polite">
            <div class="grid gap-2">
                <div class="flex items-baseline justify-between gap-3">
                    <p class="font-bold" x-text="busy ? @js($p('sending')) : @js($p('finished'))"></p>
                    <p class="tabular-nums text-[15px] text-ink-muted" x-text="`${done} / ${total}`"></p>
                </div>
                <div class="h-2.5 overflow-hidden rounded-full bg-surface-sunken">
                    <div class="h-full rounded-full bg-brand transition-[width] duration-200" x-bind:style="`width: ${Math.round(done * 100 / total)}%`"></div>
                </div>
            </div>
            <ul class="grid gap-1.5 text-[15px]">
                <li class="flex items-center gap-2" x-show="placed > 0"><x-ui.icon name="circle-check" :size="18" class="text-success" /><span x-text="@js($n('placed'))[placed === 1 ? 0 : 1].replace(':count', placed)"></span></li>
                <li class="flex items-center gap-2" x-show="kept > 0"><x-ui.icon name="image" :size="18" class="text-ink-muted" /><span x-text="@js($n('kept'))[kept === 1 ? 0 : 1].replace(':count', kept)"></span></li>
                <li class="grid gap-1" x-show="unknown.length > 0">
                    <span class="flex items-center gap-2 font-semibold text-danger"><x-ui.icon name="circle-x" :size="18" /><span x-text="@js($n('unknown'))[unknown.length === 1 ? 0 : 1].replace(':count', unknown.length)"></span></span>
                    <span class="pl-7 text-[13px] text-ink-muted" x-text="unknown.slice(0, 12).join(' · ') + (unknown.length > 12 ? ' …' : '')"></span>
                </li>
                <li class="grid gap-1" x-show="broken.length > 0">
                    <span class="flex items-center gap-2 font-semibold text-danger"><x-ui.icon name="circle-alert" :size="18" /><span x-text="@js($n('broken'))[broken.length === 1 ? 0 : 1].replace(':count', broken.length)"></span></span>
                    <span class="pl-7 text-[13px] text-ink-muted" x-text="broken.slice(0, 12).join(' · ') + (broken.length > 12 ? ' …' : '')"></span>
                </li>
            </ul>
            <x-ui.button variant="secondary" x-show="!busy" x-on:click="reset()" class="justify-self-start">{{ $p('more') }}</x-ui.button>
        </div>
    </template>
</section>
