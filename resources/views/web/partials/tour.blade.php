{{-- First-access tour (Driver.js 1.3.1, local copy). Closing or finishing records it. --}}
<link rel="stylesheet" href="{{ asset('vendor/driverjs/driver.css') }}">
<script src="{{ asset('vendor/driverjs/driver.js.iife.js') }}"></script>
<script src="{{ asset('js/onboarding.js') }}" data-complete-url="{{ route('onboarding.complete') }}" data-help-url="{{ route('help') }}" defer></script>
