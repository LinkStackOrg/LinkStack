<meta name="theme-color" content="#0e0c10">
<link rel="preload" href="{{ themeAsset('Syne-700.woff2') }}" as="font" type="font/woff2" crossorigin>
<style>
@foreach([['Syne', 700, 'Syne-700'], ['Instrument Sans', 400, 'InstrumentSans-400'], ['Instrument Sans', 600, 'InstrumentSans-600'], ['JetBrains Mono', 400, 'JetBrainsMono-400']] as [$family, $weight, $file])
@font-face{font-family:"{{ $family }}";font-weight:{{ $weight }};font-display:swap;src:url("{{ themeAsset($file.'.woff2') }}") format("woff2")}
@endforeach
</style>
