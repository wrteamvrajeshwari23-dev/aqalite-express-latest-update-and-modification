<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>{{ __('low_stock_alert') }}</title>
</head>

<body style="margin:0; padding:0; background-color:#f4f6f8; font-family: Arial, Helvetica, sans-serif;">

    <table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f4f6f8; padding:20px;">
        <tr>
            <td align="center">
                <table width="600" cellpadding="0" cellspacing="0"
                    style="background-color:#ffffff; border-radius:6px; overflow:hidden; box-shadow:0 2px 6px rgba(0,0,0,0.05);">

                    <!-- Header -->
                    <tr>
                        <td style="background-color:#37A279; padding:20px; text-align:center;">
                            <h2 style="margin:0; color:#ffffff; font-size:22px;">
                                ⚠ {{ __('low_stock_alert') }}
                            </h2>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding:25px; color:#333333;">
                            <p style="font-size:15px; margin:0 0 15px;">
                                {{ __('hello') }} <strong>{{ $seller->name }}</strong>,
                            </p>

                            <p style="font-size:14px; margin:0 0 20px;">
                                {{ __('mail_low_stock_inform_text') }}
                                <strong style="color:#dc3545;">{{ __('mail_low_on_stock') }}</strong>.
                            </p>

                            <!-- Product Box -->
                            <table width="100%" cellpadding="0" cellspacing="0"
                                style="border:1px solid #e5e5e5; border-radius:4px; margin-bottom:20px;">
                                <tr>
                                    <td style="padding:12px; background-color:#f9f9f9; font-size:14px;">
                                        <strong>{{ __('product_name') }}:</strong>
                                    </td>
                                    <td style="padding:12px; font-size:14px;">
                                        {{ $product['product_name'] }}
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:12px; background-color:#f9f9f9; font-size:14px;">
                                        <strong>{{ __('current_stock') }}:</strong>
                                    </td>
                                    <td style="padding:12px; font-size:14px; color:#dc3545;">
                                        {{ $product['current_stock'] }}
                                    </td>
                                </tr>
                            </table>

                            <p style="font-size:14px; margin:0 0 10px;">
                                {{ __('mail_low_stock_restock_text') }}
                            </p>

                            <p style="font-size:14px; margin:0;">
                                {{ __('mail_thank_you_for_prompt_attention') }}
                            </p>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color:#f1f1f1; padding:15px; text-align:center; font-size:12px; color:#666;">
                            {{ __('regards') }},<br>
                            <strong>{{ config('app.name') }}</strong>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>

</body>

</html>