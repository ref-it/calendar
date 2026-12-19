/*
 * Passt die Höhe eingebetteter Kalender automatisch an ihren Inhalt an.
 * Einbinden: <script src="https://kalender.example.org/embed.js" async></script>
 * und dem <iframe> das Attribut data-calendar-embed geben.
 */
(function () {
    window.addEventListener('message', function (event) {
        var data = event.data;
        if (!data || data.type !== 'calendar-embed:height' || typeof data.height !== 'number') {
            return;
        }

        var frames = document.querySelectorAll('iframe[data-calendar-embed]');
        for (var i = 0; i < frames.length; i++) {
            if (frames[i].contentWindow === event.source) {
                frames[i].style.height = Math.ceil(data.height) + 'px';
            }
        }
    });
})();
