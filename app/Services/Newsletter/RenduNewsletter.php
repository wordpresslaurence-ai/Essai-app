<?php

namespace App\Services\Newsletter;

use App\Models\Contact;
use App\Models\Newsletter;
use App\Models\Parametre;
use App\Services\Email\DeposeBrouillon;

/**
 * Met en page la newsletter : HTML « à l'ancienne » (tableaux, styles en ligne,
 * une colonne de 600 px), lisible dans toutes les messageries, et sa version texte.
 * Couleurs du logo Home Harmony : anthracite, or, menthe et lavande, sur un fond crème.
 */
class RenduNewsletter
{
    public const ENCRE = '#3A3846';

    public const OR = '#A88A3C';

    public const MENTHE = '#A9CFC5';

    public const LAVANDE = '#BDBDDE';

    public const FOND = '#F6F2EA';

    public const DOUX = '#77758A';

    /** Largeurs d'image possibles (fraction de la largeur du texte, 536 px). */
    public const TAILLES_IMAGE = [
        'pleine' => ['libelle' => 'Pleine largeur', 'largeur' => 536],
        'moitie' => ['libelle' => '1/2', 'largeur' => 268],
        'tiers' => ['libelle' => '1/3', 'largeur' => 179],
        'quart' => ['libelle' => '1/4', 'largeur' => 134],
    ];

    /** Polices de la marque (Google Fonts), avec des polices de secours installées partout. */
    private const POLICE_TITRE = "'Newsreader', Georgia, 'Times New Roman', serif";

    private const POLICE_TEXTE = "'Manrope', 'Helvetica Neue', Helvetica, Arial, sans-serif";

    private const POLICES_WEB = 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&family=Newsreader:opsz,wght@6..72,400;6..72,500&display=swap';

    public function html(Newsletter $n, ?Contact $contact = null, ?string $lienDesinscription = null): string
    {
        $p = Parametre::instance();
        $prenom = $contact?->prenom;
        $e = fn (?string $s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

        $blocs = '';
        foreach ($n->blocsPropres() as $bloc) {
            $blocs .= $this->bloc($bloc, $prenom);
        }

        $logo = filled($p->newsletter_logo)
            ? '<img src="'.$e(route('newsletter.image', basename($p->newsletter_logo))).'" width="110" alt="Home Harmony" style="display:block;margin:0 auto;width:110px;max-width:110px;height:auto;border:0">'
            : '<div class="titre" style="font-family:'.self::POLICE_TITRE.';font-size:24px;color:'.self::ENCRE.';letter-spacing:1px">Home Harmony</div>';

        $photo = filled($p->newsletter_photo)
            ? '<td width="76" valign="top" style="padding-right:16px"><img src="'.$e(route('newsletter.image', basename($p->newsletter_photo))).'" width="64" height="64" alt="Laurence" style="display:block;width:64px;height:64px;border-radius:32px;object-fit:cover;border:0"></td>'
            : '';
        $signature = nl2br($e(filled($p->newsletter_signature) ? $p->newsletter_signature : "Avec douceur,\nLaurence"));

        $desinscription = $lienDesinscription ?? '#';
        $adresse = filled($p->newsletter_adresse) ? $e($p->newsletter_adresse).'<br>' : '';

        return '<!DOCTYPE html>
<html lang="fr" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>'.$e($n->objet).'</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="'.self::POLICES_WEB.'" rel="stylesheet" type="text/css">
<!--[if mso]>
<style type="text/css">
td, p, a, div, span { font-family: Arial, Helvetica, sans-serif !important; }
h2, .titre, .titre a { font-family: Georgia, \'Times New Roman\', serif !important; }
</style>
<![endif]-->
</head>
<body style="margin:0;padding:0;background:'.self::FOND.';">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:'.self::FOND.'">'.$e($n->apercu).'&#8199;&#847;&#8199;&#847;&#8199;&#847;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="'.self::FOND.'" style="background:'.self::FOND.'">
<tr><td align="center" style="padding:28px 12px">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#FFFFFF;border-radius:16px">
<tr><td align="center" style="padding:32px 32px 6px">'.$logo.'</td></tr>
<tr><td align="center" style="padding:10px 32px 4px">'.$this->trait().'</td></tr>
'.$blocs.'
<tr><td style="padding:22px 32px 30px">
<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'.$photo.'<td valign="middle" style="font-family:'.self::POLICE_TEXTE.';font-size:15px;line-height:1.6;color:'.self::ENCRE.'">'.$signature.'</td></tr></table>
</td></tr>
</table>
<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px">
<tr><td align="center" style="padding:18px 24px 8px;font-family:'.self::POLICE_TEXTE.';font-size:12px;line-height:1.6;color:'.self::DOUX.'">
'.$adresse.'Vous recevez ce mail parce que vous êtes inscrit(e) à ma newsletter ou avez participé à l’une de mes activités.<br>
<a href="'.$e($desinscription).'" style="color:'.self::DOUX.';text-decoration:underline">Se désinscrire de la newsletter</a>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>';
    }

    /** Version texte (jointe au HTML : les filtres anti-spam l'apprécient). */
    public function texte(Newsletter $n, ?Contact $contact = null, ?string $lienDesinscription = null): string
    {
        $p = Parametre::instance();
        $lignes = [];

        foreach ($n->blocsPropres() as $b) {
            $lignes[] = match ($b['type']) {
                'titre' => mb_strtoupper($this->prenom((string) ($b['texte'] ?? ''), $contact?->prenom)),
                'texte' => DeposeBrouillon::texteBrut(str_replace('**', '', $this->prenom((string) ($b['texte'] ?? ''), $contact?->prenom))),
                'bouton' => trim(($b['texte'] ?? '').' : '.($b['url'] ?? ''), ' :'),
                'image' => filled($b['url'] ?? null) ? trim(($b['alt'] ?? '').' : '.$b['url'], ' :') : '',
                default => '———',
            };
        }
        $lignes[] = filled($p->newsletter_signature) ? $p->newsletter_signature : "Avec douceur,\nLaurence";
        $lignes[] = '—';
        if (filled($p->newsletter_adresse)) {
            $lignes[] = $p->newsletter_adresse;
        }
        $lignes[] = 'Se désinscrire de la newsletter : '.($lienDesinscription ?? '#');

        return implode("\n\n", array_filter($lignes, fn ($l) => $l !== ''));
    }

    /** @param  array<string, string>  $b */
    private function bloc(array $b, ?string $prenom): string
    {
        $e = fn (?string $s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

        return match ($b['type']) {
            'titre' => '<tr><td style="padding:22px 32px 4px"><h2 class="titre" style="margin:0;font-family:'.self::POLICE_TITRE.';font-weight:normal;font-size:24px;line-height:1.3;color:'.self::ENCRE.'">'.$e($this->prenom((string) ($b['texte'] ?? ''), $prenom)).'</h2></td></tr>',
            'texte' => '<tr><td style="padding:10px 32px;font-family:'.self::POLICE_TEXTE.';font-size:16px;line-height:1.65;color:'.self::ENCRE.'">'.$this->paragraphes($this->prenom((string) ($b['texte'] ?? ''), $prenom)).'</td></tr>',
            'image' => filled($b['image'] ?? null)
                ? '<tr><td align="center" style="padding:14px 32px">'.($this->avecLien(
                    '<img src="'.$e(route('newsletter.image', basename((string) $b['image']))).'" width="'.$this->largeurImage($b).'" alt="'.$e($b['alt'] ?? '').'" style="display:block;margin:0 auto;width:'.$this->largeurImage($b).'px;max-width:100%;height:auto;border:0;border-radius:12px">',
                    $b['url'] ?? null,
                )).'</td></tr>'
                : '',
            'bouton' => filled($b['url'] ?? null)
                ? '<tr><td align="center" style="padding:18px 32px">'
                    .'<a href="'.$e($b['url']).'" style="display:inline-block;background:'.self::ENCRE.';color:#FFFFFF;font-family:'.self::POLICE_TEXTE.';font-size:15px;font-weight:bold;text-decoration:none;padding:13px 28px;border-radius:999px">'.$e(($b['texte'] ?? '') ?: 'En savoir plus').'</a>'
                    .'</td></tr>'
                : '',
            default => '<tr><td align="center" style="padding:14px 32px">'.$this->trait().'</td></tr>',
        };
    }

    /** @param  array<string, string>  $b */
    private function largeurImage(array $b): int
    {
        return self::TAILLES_IMAGE[$b['taille'] ?? 'pleine']['largeur'] ?? 536;
    }

    /** Petit séparateur aux couleurs du logo : menthe, or, lavande. */
    private function trait(): string
    {
        $point = fn (string $c, int $t) => '<td width="'.($t + 8).'" align="center"><div style="width:'.$t.'px;height:'.$t.'px;border-radius:'.$t.'px;background:'.$c.';font-size:0;line-height:0">&nbsp;</div></td>';

        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'.$point(self::MENTHE, 6).$point(self::OR, 8).$point(self::LAVANDE, 6).'</tr></table>';
    }

    private function avecLien(string $html, ?string $url): string
    {
        return filled($url) && preg_match('#^https?://#i', (string) $url)
            ? '<a href="'.htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8').'" style="text-decoration:none">'.$html.'</a>'
            : $html;
    }

    private function prenom(string $texte, ?string $prenom): string
    {
        $prenom = trim((string) $prenom);

        return $prenom !== '' ? str_replace('{prenom}', $prenom, $texte) : (string) preg_replace('/[ \t]*\{prenom\}/u', '', $texte);
    }

    /**
     * Texte vers HTML : paragraphes (ligne vide), retours à la ligne, **gras**,
     * liens [texte](adresse), adresses en clair rendues cliquables.
     */
    private function paragraphes(string $texte): string
    {
        $lien = 'color:'.self::OR.';text-decoration:underline';
        $paras = preg_split('/\n\s*\n/u', trim(str_replace(["\r\n", "\r"], "\n", $texte))) ?: [];

        return implode('', array_map(function (string $para) use ($lien) {
            $h = htmlspecialchars($para, ENT_QUOTES, 'UTF-8');
            $h = (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $h);
            $h = (string) preg_replace_callback('/\[([^\[\]\n]{1,120})\]\((https?:\/\/[^\s)]+)\)/u', fn ($m) => '<a href="'.$m[2].'" style="'.$lien.'">'.$m[1].'</a>', $h);
            $h = (string) preg_replace_callback('/(?<!href=")(?<!">)\b(https?:\/\/[^\s<]+)/u', fn ($m) => '<a href="'.$m[1].'" style="'.$lien.'">'.$m[1].'</a>', $h);

            return '<p style="margin:0 0 14px">'.nl2br($h, false).'</p>';
        }, $paras));
    }
}
