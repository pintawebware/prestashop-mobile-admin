// Draws the pairing QR in the browser; the code never leaves this server.
document.addEventListener('DOMContentLoaded', function () {
    var box = document.getElementById('apimodule-pair-qr');
    var text = document.getElementById('apimodule-pair-payload');
    if (!box || !text || typeof qrcode === 'undefined') {
        return;
    }
    var qr = qrcode(0, 'M');
    qr.addData(text.value);
    qr.make();
    box.innerHTML = qr.createImgTag(5, 12);
});
