/* Keyboard hints for prose; gentle formatting for names and locations only. */
(function () {
    function setup(root) {
        root.querySelectorAll('input, textarea').forEach(function (field) {
            var type = (field.type || '').toLowerCase();
            var key = ((field.name || '') + ' ' + (field.id || '')).toLowerCase();
            if (/email|password|url|hidden|number|tel|file|search/.test(type) || /token|secret|key|slug|code|stripe|nonce|username/.test(key)) {
                field.setAttribute('autocapitalize', 'off');
                return;
            }
            if (/^(full_name|first_name|last_name|display_name|location|_gb_location|ref[12]_name|ref[12]_address|toa_name)$/.test(field.name || '')) {
                field.setAttribute('autocapitalize', 'words');
                field.addEventListener('change', function () {
                    // Preserve intentional mixed case (McDonald), accents and punctuation.
                    field.value = field.value.replace(/(^|[\s-])(\p{Ll})/gu, function (_, gap, letter) { return gap + letter.toLocaleUpperCase('en-GB'); });
                });
            } else if (field.tagName === 'TEXTAREA') {
                field.setAttribute('autocapitalize', 'sentences');
            }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setup(document); });
    else setup(document);
})();
