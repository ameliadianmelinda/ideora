{{-- Plain text version of emails/action. Not HTML, so nothing is escaped (an escaped "&" would break the link) --}}
{!! $greeting !!}

{!! implode("\n\n", $introLines) !!}

{!! $actionText !!}:
{!! $actionUrl !!}

{!! implode("\n\n", $outroLines) !!}

{!! $salutation !!}
