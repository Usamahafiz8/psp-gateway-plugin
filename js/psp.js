document.addEventListener('DOMContentLoaded', function() {
    const payBtn = document.getElementById('psp-pay-btn');
    const linkBtn = document.getElementById('psp-link-btn');
    if (!payBtn) return;

    payBtn.addEventListener('click', function() {
        const amount = this.getAttribute('data-amount');
        const description = this.getAttribute('data-description');

        fetch(pspData.restUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': pspData.nonce
            },
            body: JSON.stringify({ amount, description })
        })
        .then(res => res.json())
        .then(data => {
            if (data.error) {
                alert(data.error.message || data.error);
            } else {
                window.location.href = data.url;
            }
        })
        .catch(() => alert('Unknown error occurred'));
    });

    if (linkBtn) {
        linkBtn.addEventListener('click', function() {
            const amount = this.getAttribute('data-amount');
            const description = this.getAttribute('data-description');

            fetch(pspData.restUrlCreateLink, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': pspData.nonce
                },
                body: JSON.stringify({ amount, description })
            })
            .then(res => res.json())
            .then(data => {
                if (data.error) {
                    alert(data.error.message || data.error);
                } else {
                    window.prompt('Share this payment link:', data.url);
                }
            })
            .catch(() => alert('Unknown error occurred'));
        });
    }
});
