import QRCode from 'qrcode';

// QR code d'un lien d'entrée (page Encarts) : dessiné dans le navigateur, rien n'est envoyé ailleurs.
window.dessinerQr = (canvas, texte) => QRCode.toCanvas(canvas, texte, { width: 168, margin: 1 });

// Copie une image (encart) dans le presse-papiers, pour la coller dans WhatsApp Web.
// Les navigateurs n'acceptent que le PNG : l'image est redessinée au besoin.
window.copierImage = async (url) => {
    const blob = await (await fetch(url, { credentials: 'same-origin' })).blob();
    const bitmap = await createImageBitmap(blob);
    const canvas = document.createElement('canvas');
    canvas.width = bitmap.width;
    canvas.height = bitmap.height;
    canvas.getContext('2d').drawImage(bitmap, 0, 0);
    const png = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
    await navigator.clipboard.write([new ClipboardItem({ 'image/png': png })]);
};

// Lien « [texte cliquable](https://…) » écrit dans les mails rédigés par l'assistant.
const LIEN = /\[([^\[\]\n]{1,120})\]\((https?:\/\/[^\s)]+)\)/g;
const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

// Version texte brut (WhatsApp, copie simple) : « Découvrir la journée : https://… »
// seul sur sa ligne, « Découvrir la journée (https://…) » dans une phrase.
window.texteBrut = (texte) => texte.split('\n').map((ligne) => {
    const seul = ligne.match(/^\s*\[([^\[\]\n]{1,120})\]\((https?:\/\/[^\s)]+)\)\s*$/);
    if (seul) { return seul[1].trim() + ' : ' + seul[2]; }
    return ligne.replace(LIEN, (m, libelle, url) => libelle.trim() + ' (' + url + ')');
}).join('\n');

// Texte vers HTML aux liens cliquables :
//  - « [Découvrir la journée](https://…) » : seul « Découvrir la journée » est cliquable ;
//  - sinon, sur une ligne « Libellé : https://… », le libellé devient le lien.
window.texteVersHtml = (texte) => texte.split('\n').map((ligne) => {
    if (ligne.match(LIEN)) {
        let html = '';
        let dernier = 0;
        for (const m of ligne.matchAll(LIEN)) {
            html += esc(ligne.slice(dernier, m.index)) + '<a href="' + m[2].replace(/"/g, '%22') + '">' + esc(m[1].trim()) + '</a>';
            dernier = m.index + m[0].length;
        }
        return html + esc(ligne.slice(dernier));
    }
    const m = ligne.match(/(https?:\/\/\S+)/);
    if (!m) { return esc(ligne); }
    const url = m[1];
    const avant = ligne.slice(0, m.index);
    const apres = ligne.slice(m.index + url.length);
    const puceMatch = avant.match(/^[\s\-–•*]+/);
    const puce = puceMatch ? puceMatch[0] : '';
    const label = avant.replace(/^[\s\-–•*]+/, '').replace(/[\s:–-]+$/, '').trim();
    return esc(puce) + '<a href="' + url.replace(/"/g, '%22') + '">' + esc(label || url) + '</a>' + esc(apres);
}).join('<br>');

// Copie un texte avec ses liens cliquables (et sa version texte brut, pour les champs simples).
window.copierAvecLiens = async function (texte) {
    try {
        await navigator.clipboard.write([new ClipboardItem({
            'text/html': new Blob([window.texteVersHtml(texte)], { type: 'text/html' }),
            'text/plain': new Blob([window.texteBrut(texte)], { type: 'text/plain' }),
        })]);
    } catch (e) {
        await navigator.clipboard.writeText(window.texteBrut(texte));
    }
};
