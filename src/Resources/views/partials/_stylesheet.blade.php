{{-- The version is read off the published file. Typed by hand it gets forgotten,
     and browsers and Cloudflare go on using the old file for as long as the
     address stays the same. --}}
@php $hrStylesheet = public_path('vendor/hr-manager/css/hr-manager.css'); @endphp
<link rel="stylesheet" href="{{ asset('vendor/hr-manager/css/hr-manager.css') }}?v={{ is_file($hrStylesheet) ? substr(md5_file($hrStylesheet), 0, 8) : '' }}">
