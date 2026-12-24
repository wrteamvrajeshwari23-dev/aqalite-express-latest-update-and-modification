{{-- An e-mail without the store's header and footer: only the message (used when Send Mail has
     "Add default header and footer" switched off). --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $subject ?? '' }}</title>
</head>

<body style="margin:0; padding:0;">
    @if (isset($type))
        @include('mail/' . $type)
    @endif
</body>

</html>
