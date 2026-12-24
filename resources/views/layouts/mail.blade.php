@php
    // Shared header + footer for every e-mail. Nothing static here: the header is the store's logo and name, the footer
    // shows the store's own contact details from Store Settings (only the ones that are filled in).
    $pick = function ($value) {
        // Translatable settings are stored as {"en": "...", "ar": "..."}: use the current language, then English, then any.
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        if (!is_array($decoded)) {
            return trim((string) $value);
        }
        $lang = app()->getLocale();
        foreach ([$lang, 'en'] as $code) {
            if (!empty($decoded[$code])) {
                return trim((string) $decoded[$code]);
            }
        }
        foreach ($decoded as $v) {
            if (is_string($v) && trim($v) !== '') {
                return trim($v);
            }
        }
        return '';
    };

    $app_name = $pick(\App\Models\Setting::get_value('app_name')) ?: 'eMarket';
    $support_email = trim((string) \App\Models\Setting::get_value('support_email'));
    $support_number = trim((string) \App\Models\Setting::get_value('support_number'));
    $store_address = $pick(\App\Models\Setting::get_value('store_address'));
    $copyright = \App\Helpers\CommonHelper::resolveCopyrightYear($pick(\App\Models\Setting::get_value('copyright_details')));
    if ($copyright === '') {
        $copyright = __('mail_copyright_all_rights_reserved', ['year' => date('Y'), 'app_name' => $app_name]);
    }
    $website = trim((string) \App\Models\Setting::get_value('website_url')) ?: url('/');

    $logo = \App\Models\Setting::get_value('logo');
    $logo_full_path = $logo ? \App\Helpers\MediaStorage::url($logo) : asset('images/favicon.png');

    // Mails written by the admin (promotional) carry their own wording; the sign-off is only for the automatic mails
    // whose template has none of its own.
    $show_sign_off = !in_array($type ?? '', ['promotional_mail', 'low_stock'], true);
    $preheader = trim((string) ($preheader ?? ''));
@endphp
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ app()->getLocale() }}">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="x-apple-disable-message-reformatting" />
    <title>{{ $app_name }}</title>
    <style type="text/css">
        body { width: 100% !important; margin: 0; padding: 0; background-color: #f4f5f7; -webkit-font-smoothing: antialiased; }
        table { border-collapse: collapse; mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        img { border: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; }
        a { color: #37a279; }
        .mail-content img { max-width: 100% !important; height: auto !important; }
        @media only screen and (max-width: 640px) {
            .container { width: 100% !important; }
            .px { padding-left: 20px !important; padding-right: 20px !important; }
            .footer-col { display: block !important; width: 100% !important; text-align: left !important; padding-top: 6px !important; }
        }
    </style>
</head>

<body style="margin:0; padding:0; background-color:#f4f5f7;">
    @if ($preheader !== '')
        <div style="display:none; font-size:1px; color:#f4f5f7; line-height:1px; max-height:0; max-width:0; opacity:0; overflow:hidden;">{{ $preheader }}</div>
    @endif

    <table role="presentation" border="0" width="100%" cellpadding="0" cellspacing="0" bgcolor="#f4f5f7" style="background-color:#f4f5f7;">
        <tr>
            <td align="center" style="padding: 24px 12px;">
                <table role="presentation" border="0" width="600" cellpadding="0" cellspacing="0" class="container"
                    style="width:600px; max-width:600px; background-color:#ffffff; border:1px solid #e4e7ec; border-radius:12px; overflow:hidden;">

                    <!-- header: the store's logo and name -->
                    <tr>
                        <td class="px" style="padding: 20px 32px; border-bottom: 1px solid #eef0f3;">
                            <table role="presentation" border="0" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td align="left" valign="middle">
                                        <a href="{{ $website }}" style="text-decoration:none; color:#1f2937;">
                                            <img src="{{ $logo_full_path }}" alt="{{ $app_name }}" height="40"
                                                style="display:inline-block; height:40px; width:auto; max-width:160px; vertical-align:middle;" />
                                        </a>
                                    </td>
                                    <td align="right" valign="middle"
                                        style="font-family: Arial, Helvetica, sans-serif; font-size:16px; font-weight:700; color:#1f2937;">
                                        <a href="{{ $website }}" style="text-decoration:none; color:#1f2937;">{{ $app_name }}</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- content -->
                    <tr>
                        <td class="px mail-content"
                            style="padding: 28px 32px; font-family: Arial, Helvetica, sans-serif; font-size:15px; line-height:24px; color:#374151;">
                            @yield('content')

                            @if ($show_sign_off)
                                <p style="margin: 28px 0 0; line-height:24px; color:#374151;">
                                    {{ __('thanks_and_regards') !== 'thanks_and_regards' ? __('thanks_and_regards') : 'Thanks & Regards' }},<br>
                                    <strong>{{ $app_name }}</strong>
                                </p>
                            @endif
                        </td>
                    </tr>

                    <!-- footer: the store's contact details from Store Settings -->
                    <tr>
                        <td class="px"
                            style="padding: 22px 32px; background-color:#f9fafb; border-top:1px solid #eef0f3; font-family: Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; color:#6b7280;">
                            <div style="font-size:14px; font-weight:700; color:#1f2937;">{{ $app_name }}</div>
                            @if ($store_address !== '')
                                <div style="margin-top:4px;">{{ $store_address }}</div>
                            @endif

                            @if ($support_email !== '' || $support_number !== '')
                                <table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin-top:10px;">
                                    <tr>
                                        @if ($support_email !== '')
                                            <td class="footer-col" style="padding-right:18px; font-size:13px; color:#6b7280;">
                                                &#9993;&nbsp;<a href="mailto:{{ $support_email }}" style="color:#37a279; text-decoration:none;">{{ $support_email }}</a>
                                            </td>
                                        @endif
                                        @if ($support_number !== '')
                                            <td class="footer-col" style="font-size:13px; color:#6b7280;">
                                                &#9742;&nbsp;<a href="tel:{{ preg_replace('/[^\d+]/', '', $support_number) }}" style="color:#37a279; text-decoration:none;">{{ $support_number }}</a>
                                            </td>
                                        @endif
                                    </tr>
                                </table>
                            @endif

                            <div style="margin-top:14px; padding-top:12px; border-top:1px solid #e5e7eb; font-size:12px; color:#9ca3af;">
                                {{ $copyright }}
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
