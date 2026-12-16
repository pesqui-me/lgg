{{-- Une case de « Où arrivent les paiements » : le compte choisi à ce niveau, ou le choix au-dessus ; dessous, où l'argent arrivera vraiment. --}}
<select id="{{ $id }}" class="{{ $select }}" x-on:change="$wire.setRoute('{{ $scope }}', '{{ $line['method']->value }}', $event.target.value)">
    <option value="" @selected($cell['chosen'] === '')>{{ $scope === 'all' ? $t('routes.each_branch') : ($cell['inherited'] !== null ? $t('routes.same_as_all') : $t('routes.auto')) }}</option>
    @foreach ($cell['options'] as $option)
        <option value="{{ $option->public_id }}" @selected($cell['chosen'] === $option->public_id)>{{ $option->title() }}</option>
    @endforeach
</select>
@if ($scope !== 'all')
    <p @class(['mt-1 text-[12px]', 'font-semibold text-warning' => $cell['result'] === null, 'text-ink-muted' => $cell['result'] !== null])>
        {{ $cell['result'] !== null ? $t('routes.arrives', ['account' => $cell['result']]) : $t('routes.unsorted') }}
    </p>
@endif
