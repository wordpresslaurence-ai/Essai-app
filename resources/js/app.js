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

// Copie un texte avec ses liens rendus cliquables (« Libellé : https://… » devient un lien « Libellé »).
window.copierAvecLiens = async function (texte) {
    const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const lignes = texte.split('\n').map((ligne) => {
        const m = ligne.match(/(https?:\/\/\S+)/);
        if (!m) { return esc(ligne); }
        const url = m[1];
        const avant = ligne.slice(0, m.index);
        const apres = ligne.slice(m.index + url.length);
        const puceMatch = avant.match(/^[\s\-–•*]+/);
        const puce = puceMatch ? puceMatch[0] : '';
        const label = avant.replace(/^[\s\-–•*]+/, '').replace(/[\s:–-]+$/, '').trim();
        const href = url.replace(/"/g, '%22');
        return esc(puce) + '<a href="' + href + '">' + esc(label || url) + '</a>' + esc(apres);
    });
    const html = lignes.join('<br>');
    try {
        await navigator.clipboard.write([new ClipboardItem({
            'text/html': new Blob([html], { type: 'text/html' }),
            'text/plain': new Blob([texte], { type: 'text/plain' }),
        })]);
    } catch (e) {
        await navigator.clipboard.writeText(texte);
    }
};
