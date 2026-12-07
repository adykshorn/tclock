document.addEventListener('DOMContentLoaded', () => {
    const clock = document.querySelector('[data-current-time]');
    if (clock) {
        const render = () => {
            const now = new Date();
            clock.textContent = now.toLocaleTimeString([], {
                hour: 'numeric',
                minute: '2-digit',
                second: '2-digit',
            });
        };
        render();
        setInterval(render, 1000);
    }
});

