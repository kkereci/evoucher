<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>E-Kupon</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Kumbh+Sans&display=swap');
        
        /* Responsive CSS for email */
        @media screen and (max-width: 640px) {
            .main-table {
                width: 100% !important;
                min-width: 320px !important;
            }
            .content-padding {
                padding: 20px 15px !important;
            }
            .font-large {
                font-size: 28px !important;
            }
            .font-medium {
                font-size: 18px !important;
            }
            .font-small {
                font-size: 16px !important;
            }
        }
        
        /* Fallback for clients that don't support background images */
        .email-container {
            background-color: #ffffff !important;
        }
    </style>
</head>
<body style="margin: 0; padding: 0; font-family: 'Kumbh Sans', Arial, sans-serif; background-color: #f8f9fb;">

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f8f9fb; padding: 20px; text-align: center;">
    <tr>
        <td align="center">
            <table width="100%" cellpadding="0" cellspacing="0" border="0" class="main-table email-container" style="max-width: 600px; background-repeat: no-repeat; background-size: cover; background-position: center; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.05); font-family: 'Kumbh Sans', Arial, sans-serif;"
                   background="{{ $message->embed(public_path('images/mail/bg.png')) }}">

                <tr>
    <td>
        <!-- Banner image -->
        <img src="{{ $message->embed($headerImagePath) }}" alt="IdentiTek Banner"
             width="600"
             style="display: block; width: 100%; max-width: 600px;">
    </td>
</tr>

<tr>
    <td align="center" style="padding-top: 20px; padding-bottom: 10px;">
        <!-- Social icons, centered -->
        <table cellpadding="0" cellspacing="0" border="0" style="margin: 0 auto;">
            <tr>
                <td style="padding: 0 5px;">
                    <a href="https://www.facebook.com/IdentiTekAlbania" target="_blank">
                        <img src="{{ $message->embed(public_path('images/mail/socials/facebook.png')) }}" alt="Facebook" width="24" height="24">
                    </a>
                </td>
                <td style="padding: 0 5px;">
                    <a href="https://www.instagram.com/identitek_sh.a" target="_blank">
                        <img src="{{ $message->embed(public_path('images/mail/socials/instagram.png')) }}" alt="Instagram" width="24" height="24">
                    </a>
                </td>
                <td style="padding: 0 5px;">
                    <a href="https://www.linkedin.com/company/identitek-albania/mycompany/" target="_blank">
                        <img src="{{ $message->embed(public_path('images/mail/socials/linkedin.png')) }}" alt="LinkedIn" width="24" height="24">
                    </a>
                </td>
            </tr>
        </table>
    </td>
</tr>

                <tr>
                    <td class="content-padding" style="padding: 30px; text-align: center;">
                        <p class="font-medium" style="font-size: 20px; color: #000; margin: 0 0 15px 0;">Përshëndetje {{ $buyerName }},</p>

                        <h2 class="font-large" style="color: #007BFF; font-size: 35px; margin: 10px 0 20px 0; line-height: 1.2;">
                            Faleminderit që zgjodhët shërbimet tona!
                        </h2>

                        <p class="font-medium" style="font-size: 20px; color: #000; line-height: 1.4; margin: 0 0 20px 0;">
                            Blerja e kuponit tuaj elektronik u realizua me sukses. Tani mund ta përdorni në një nga zyrat e aplikimit të IdentiTek për të marrë shërbimin e zgjedhur.<br><br>
                            Detajet e kuponit i gjeni bashkëngjitur në këtë email.
                        </p>
                        
                        <p class="font-small" style="font-size: 18px; font-weight: bold; color: #000000; margin: 20px 0 0 0; line-height: 1.3; border: 2px solid #007BFF; padding: 15px; border-radius: 8px; background-color: rgba(0,123,255,0.05);">
                            ⚠️ Ju lutemi, mbani në vëmendje: Ky email përmban informacion konfidencial dhe është i destinuar vetëm për personin për të cilin është realizuar blerja e kuponit.
                        </p>
                    </td>
                </tr>

                <tr>
                    <td>
                        <img src="{{ $message->embed($footerPath) }}" alt="IdentiTek Footer" width="600" style="display: block; width: 100%; max-width: 600px;">
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

</body>
</html>
