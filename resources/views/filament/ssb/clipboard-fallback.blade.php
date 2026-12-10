<script>
    if (! window.navigator.clipboard) {
        const writeText = (text) => new Promise((resolve, reject) => {
            const field = document.createElement('textarea');

            field.value = text;
            field.setAttribute('readonly', '');
            field.style.position = 'fixed';
            field.style.opacity = '0';
            document.body.appendChild(field);
            field.select();

            try {
                document.execCommand('copy') ? resolve() : reject(new Error('Copy command was rejected.'));
            } catch (error) {
                reject(error);
            } finally {
                document.body.removeChild(field);
            }
        });

        Object.defineProperty(window.navigator, 'clipboard', {
            value: { writeText },
            configurable: true,
        });
    }
</script>
