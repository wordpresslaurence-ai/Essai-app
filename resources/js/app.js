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
