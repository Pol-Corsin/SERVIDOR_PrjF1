/* S'executa ABANS de pintar (es carrega al <head>): aplica el tema desat i evita el parpelleig del tema equivocat.
   És un fitxer a part (i no un <script> dins l'HTML) perquè la Content-Security-Policy no permet scripts en línia. */
(function () {
    var d = document.documentElement;
    d.classList.add('js');
    try {
        var t = localStorage.getItem('theme');
        if (t === 'light' || t === 'dark') { d.setAttribute('data-theme', t); }
    } catch (e) { /* localStorage bloquejat: s'usa el tema del sistema */ }
})();
