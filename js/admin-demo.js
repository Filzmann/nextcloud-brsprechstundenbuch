(function() {
    'use strict';
    const l10n = (window.BrSprechstundenbuch && window.BrSprechstundenbuch.l10n) || { t: function(key) { return key; } };
    const status = document.getElementById('brsprech-demo-status');
    const notice = document.getElementById('brsprech-demo-notice');
    if (!status || !notice) return;

    function setStatus(text) {
        status.textContent = text;
    }

    async function post(url) {
        const response = await fetch(window.OC.generateUrl(url), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'requesttoken': window.OC.requestToken },
            body: JSON.stringify({ confirmed: true })
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.error || response.statusText);
        return data;
    }

    function wireAction(confirmId, buttonId, url, pendingText, successText, failureText, onSuccess) {
        const confirmBox = document.getElementById(confirmId);
        const button = document.getElementById(buttonId);
        if (!confirmBox || !button) return;
        confirmBox.addEventListener('change', function() { button.disabled = !confirmBox.checked; });
        button.addEventListener('click', async function() {
            if (!confirmBox.checked || button.disabled) return;
            button.disabled = true;
            notice.hidden = false;
            notice.className = '';
            notice.textContent = pendingText;
            try {
                await post(url);
                notice.textContent = successText;
                confirmBox.checked = false;
                if (onSuccess) onSuccess();
            } catch (error) {
                notice.textContent = error.message || failureText;
                button.disabled = false;
            }
        });
    }

    wireAction(
        'brsprech-demo-confirm',
        'brsprech-demo-install',
        '/apps/brsprechstundenbuch/api/admin/demo-pack/install',
        l10n.t('Demo-Pack wird installiert …'),
        l10n.t('Demo-Sprechstunden mit synthetischen Einträgen wurden angelegt.'),
        l10n.t('Das Demo-Pack konnte nicht installiert werden.'),
        function() { setStatus(l10n.t('Demo-Pack ist aktiv.')); }
    );
    wireAction(
        'brsprech-demo-cleanup-confirm',
        'brsprech-demo-cleanup',
        '/apps/brsprechstundenbuch/api/admin/demo-pack/cleanup',
        l10n.t('Demo-Pack wird entfernt …'),
        l10n.t('Demo-Sprechstunden und Demokonto wurden entfernt.'),
        l10n.t('Das Demo-Pack konnte nicht entfernt werden.'),
        function() { setStatus(l10n.t('Demo-Pack ist nicht aktiv.')); }
    );
}());
