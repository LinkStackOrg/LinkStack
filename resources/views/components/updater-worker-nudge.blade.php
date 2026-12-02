<script>
    (() => {
        const nudgeWorker = () => {
            fetch(@json(route('updater.nudge')), {
                method: 'POST',
                credentials: 'omit',
                headers: { 'Accept': 'application/json' },
                keepalive: true
            }).catch(error => console.warn('Updater worker nudge failed.', error));
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', nudgeWorker, { once: true });
        } else {
            nudgeWorker();
        }
        document.addEventListener('livewire:navigated', nudgeWorker);
    })();
</script>
