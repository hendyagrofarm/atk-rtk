{{-- Ikon tab browser: logo bundar Portal ATK-RTK (sumber: public/images/logo2.png).
     Naikkan $v bila file ikon diganti agar browser tidak memakai ikon lama dari cache. --}}
@php($v = 2)
<link rel="icon" href="{{ asset('favicon.ico') }}?v={{ $v }}" sizes="48x48">
<link rel="icon" type="image/png" href="{{ asset('favicon-32.png') }}?v={{ $v }}" sizes="32x32">
<link rel="icon" type="image/png" href="{{ asset('favicon-192.png') }}?v={{ $v }}" sizes="192x192">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v={{ $v }}">
