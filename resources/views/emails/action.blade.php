{{-- Ideora email with one button. Used by the mails in AppServiceProvider (MailMessage data).
     Email apps ignore stylesheets and scripts, so: tables, inline styles, and the logo loaded from the public GitHub repo
     (Gmail lists a logo sent inside the email as an attachment, and cannot reach a local server).
     Kept free of hidden text and bare links, which spam filters distrust; the text version has the full link. --}}
@php $font = "font-family:Inter,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;"; @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f1fa;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f3f1fa" style="background-color:#f3f1fa;">
        <tr>
            <td align="center" style="padding:32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px;">
                    <tr>
                        <td align="center" bgcolor="#100f1b" style="background-color:#100f1b;border-radius:16px 16px 0 0;border-bottom:3px solid #7f22fe;padding:0;">
                            {{-- When an email app blocks images, the styled alt text shows the name instead --}}
                            <img src="https://raw.githubusercontent.com/ameliadianmelinda/ideora/main/public/assets/icon-images/ideora.png" width="214" height="110" alt="ideora" style="display:block;border:0;{{ $font }}font-size:24px;line-height:110px;font-weight:700;text-align:center;color:#ffffff;">
                        </td>
                    </tr>
                    <tr>
                        <td bgcolor="#ffffff" style="background-color:#ffffff;border-radius:0 0 16px 16px;padding:32px 28px;{{ $font }}">
                            <h1 style="margin:0 0 20px;font-size:21px;line-height:1.35;font-weight:700;color:#18181b;">{{ $subject }}</h1>
                            <p style="margin:0 0 8px;font-size:15px;line-height:1.6;color:#3f3f46;">{{ $greeting }}</p>
                            @foreach ($introLines as $line)
                                <p style="margin:0 0 8px;font-size:15px;line-height:1.6;color:#3f3f46;">{{ $line }}</p>
                            @endforeach

                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0;">
                                <tr>
                                    <td bgcolor="#7f22fe" style="background-color:#7f22fe;border-radius:10px;">
                                        <a href="{{ $actionUrl }}" target="_blank" style="display:inline-block;padding:13px 26px;{{ $font }}font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;">{{ $actionText }}</a>
                                    </td>
                                </tr>
                            </table>

                            @foreach ($outroLines as $line)
                                <p style="margin:0 0 8px;font-size:14px;line-height:1.6;color:#52525b;">{{ $line }}</p>
                            @endforeach
                            <p style="margin:20px 0 0;font-size:14px;line-height:1.6;color:#3f3f46;">{{ $salutation }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:20px 16px 0;{{ $font }}font-size:12px;line-height:1.6;color:#71717a;">Email otomatis dari Ideora, tidak perlu dibalas.</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
