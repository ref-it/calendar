{{-- Texte für resources/js/calendar.js --}}
<script type="application/json" id="calendar-texts" nonce="{{ Vite::cspNonce() }}">{!! json_encode(__('calendar.script'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
