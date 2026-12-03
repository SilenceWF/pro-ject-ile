/** The running timer in the header: counts up from when it started. */
export default ({ started }) => ({
    elapsed: '0:00:00',
    init() {
        const from = new Date(started).getTime();
        const tick = () => {
            const s = Math.max(0, Math.floor((Date.now() - from) / 1000));
            const pad = (n) => String(n).padStart(2, '0');
            this.elapsed = `${Math.floor(s / 3600)}:${pad(Math.floor((s % 3600) / 60))}:${pad(s % 60)}`;
        };
        tick();
        setInterval(tick, 1000);
    },
});
