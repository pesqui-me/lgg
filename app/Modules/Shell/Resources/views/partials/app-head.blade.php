{{-- Application installable : manifeste, icônes et couleur de la barre du téléphone. --}}
@inject('appIcons', \App\Modules\Shell\Queries\AppIcons::class)
<link rel="manifest" href="{{ route('app.manifest') }}">
<meta name="theme-color" content="#ffffff">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ trim($brand->name) !== '' ? $brand->name : config('app.name') }}">
<link rel="apple-touch-icon" href="{{ route('app.icon', ['variant' => '180']) }}?v={{ $appIcons->version() }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ route('app.icon', ['variant' => '192']) }}?v={{ $appIcons->version() }}">
