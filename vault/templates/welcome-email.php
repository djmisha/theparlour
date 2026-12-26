<?php
declare(strict_types=1);

/**
 * Render the Conservatory welcome email.
 *
 * $name may be the applicant's raw name; HTML output is escaped here.
 *
 * @return array{subject: string, html: string, text: string}
 */
function vault_render_welcome_email(string $name): array
{
    $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $plainName = trim(preg_replace('/[\r\n\0]+/', ' ', $name) ?? $name);
    if ($plainName === '') {
        $plainName = 'Friend';
        $safeName = 'Friend';
    }

    $subject = 'Your Declaration of Intent Has Been Recorded';

    $text = <<<TEXT
{$plainName},

Your declaration of intent has been recorded in the Conservatory's ledger.

The Conservatory of Conjury is a selective institution, and it admits students in limited, periodic cohorts. Your name is under consideration. When the next cohort opens, those whose declarations have been recorded will be summoned.

If anything else comes to mind, reply directly to this letter. It will reach keeper@parloursociety.org.

The path awaits.

The Conservatory of Conjury
The Parlour
TEXT;

    $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$subject}</title>
</head>
<body style="margin:0;padding:0;background-color:#0a0a0a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#0a0a0a;margin:0;padding:0;">
        <tr>
            <td align="center" style="padding:32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;background-color:#141414;border:1px solid #c9a959;">
                    <tr>
                        <td style="padding:36px 32px 12px;text-align:center;border-bottom:1px solid #c9a959;">
                            <p style="margin:0;font-family:Georgia,'Times New Roman',serif;font-size:13px;letter-spacing:0.18em;text-transform:uppercase;color:#c9a959;">The Conservatory of Conjury</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px;font-family:Georgia,'Times New Roman',serif;color:#e8e4dc;font-size:18px;line-height:1.65;">
                            <p style="margin:0 0 18px;">{$safeName},</p>
                            <p style="margin:0 0 18px;">Your declaration of intent has been recorded in the Conservatory's ledger.</p>
                            <p style="margin:0 0 18px;">The Conservatory of Conjury is a selective institution, and it admits students in limited, periodic cohorts. Your name is under consideration. When the next cohort opens, those whose declarations have been recorded will be summoned.</p>
                            <p style="margin:0 0 18px;">If anything else comes to mind, reply directly to this letter. It will reach <a href="mailto:keeper@parloursociety.org" style="color:#c9a959;text-decoration:none;">keeper@parloursociety.org</a>.</p>
                            <p style="margin:24px 0 0;font-style:italic;color:#c9a959;">The path awaits.</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:0 32px 32px;font-family:Georgia,'Times New Roman',serif;color:#a09c94;font-size:14px;line-height:1.5;text-align:center;">
                            The Parlour
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;

    return [
        'subject' => $subject,
        'html' => $html,
        'text' => $text,
    ];
}
