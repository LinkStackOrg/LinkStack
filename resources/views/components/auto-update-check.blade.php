<script>
    (() => {
        const checkForUpdates = () => {
            fetch(@json(route('updater.auto-check')), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? ''
                },
                keepalive: true
            }).catch(error => console.warn('Automatic update check failed.', error));
        };

        checkForUpdates();
        window.setInterval(checkForUpdates, 30 * 60 * 1000);
        document.addEventListener('livewire:navigated', checkForUpdates);
    })();
</script>
