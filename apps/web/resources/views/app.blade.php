<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @php($brand = app(\App\Platform\Brand\Brand::class))
    <meta name="theme-color" content="{{ $brand->get()['menu'] }}">
    <meta name="description" content="Large farmer programmes, from the first seedling to the final payment, in one system that anybody can use.">
    @unless(config('tshala.launched'))
    <meta name="robots" content="noindex">
    @endunless
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! $brand->css() !!}</style>
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
