{{--
    Fotos leves: input[data-shrink] troca cada foto por uma de até 1400 px antes de enviar. Envia rápido no 4G, a loja
    abre rápido e a foto vai sem o local em que foi tirada (o celular grava o GPS no arquivo). Avisa com "shrunk".
--}}
<script>
document.querySelectorAll('input[data-shrink]').forEach(function (input) {
    var turn = 0;
    function shrink(file) {
        if (!window.createImageBitmap) return Promise.resolve(file);
        return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bitmap) {
            var scale = Math.min(1, 1400 / Math.max(bitmap.width, bitmap.height)), canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale); canvas.height = Math.round(bitmap.height * scale);
            var g = canvas.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, canvas.width, canvas.height);
            g.drawImage(bitmap, 0, 0, canvas.width, canvas.height); bitmap.close();
            return new Promise(function (ok) { canvas.toBlob(function (blob) { ok(blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.85); });
        }).catch(function () { return file; });
    }
    input.addEventListener('change', function () {
        var mine = ++turn, button = input.form && input.form.querySelector('button[type=submit],button:not([type])');
        if (button) button.disabled = true;
        Promise.all(Array.from(input.files).map(shrink)).then(function (files) {
            if (mine !== turn) return;
            try { var list = new DataTransfer(); files.forEach(function (f) { list.items.add(f); }); input.files = list.files; } catch (e) { /* navegador antigo: vai a foto original */ }
        }).finally(function () { if (mine !== turn) return; if (button) button.disabled = false; input.dispatchEvent(new Event('shrunk')); });
    });
});
</script>
