/**
 * Patching bench: which port or device is selected, and the cable lines.
 * The ports are rendered by the server; nothing here decides what may be
 * connected.
 *
 * The cables come from the root element's data-cables attribute, read again
 * after every Livewire update.
 */
const SVG = 'http://www.w3.org/2000/svg';

export default (focusDevice = null) => ({
    cables: [],
    port: null,
    device: null,
    showAll: false,
    portName: '',

    init() {
        this.cables = JSON.parse(this.$root.dataset.cables);
        this.device = focusDevice;

        // After every update, not only when the cables change: swapping the
        // sides moves the ports and leaves the cables as they were.
        this._unhook = window.Livewire.hook('morphed', ({ component }) => {
            if (component.id === this.$wire.id) this.refresh();
        });
        // Panels wrap differently at every width, so the lines move with them.
        this._size = new ResizeObserver(() => this.draw());
        if (this.$refs.bench) this._size.observe(this.$refs.bench);

        this.$watch('showAll', () => this.draw());
        this.$nextTick(() => {
            this.draw();
            if (focusDevice !== null) {
                this.$root.querySelector(`[data-device="${focusDevice}"]`)?.scrollIntoView({ block: 'center' });
            }
        });
    },

    destroy() {
        this._unhook?.();
        this._size?.disconnect();
    },

    /** The place on one side changed: the page now holds other ports. */
    refresh() {
        this.cables = JSON.parse(this.$root.dataset.cables);
        this.$nextTick(() => {
            if (this._jumpTo != null && this.element(this._jumpTo)) this.show(this._jumpTo);
            else if (this.port !== null && !this.element(this.port)) this.clear();
            this._jumpTo = null;
            this.draw();
        });
    },

    element(port) {
        return this.$root.querySelector(`[data-port="${port}"]`);
    },

    pick(port) {
        if (this.port === port) return this.clear();
        this.port = port;
        this.device = null;
        this.portName = this.element(port).getAttribute('aria-label');
        this.draw();
    },

    pickDevice(device) {
        const same = this.device === device;
        this.clear();
        if (!same) this.device = device;
        this.draw();
    },

    clear() {
        this.port = null;
        this.device = null;
        this.draw();
    },

    get cable() {
        return this.cables.find((c) => c.ends.some((e) => e.port === this.port)) ?? null;
    },

    /** The other end of the selected cable. */
    get far() {
        return this.cable?.ends.find((e) => e.port !== this.port) ?? {};
    },

    get cableText() {
        const c = this.cable;
        return c ? [c.type, c.label, c.length && `${c.length} m`].filter(Boolean).join(' · ') : '';
    },

    show(port) {
        this.port = null;
        this.pick(port);
        this.element(port).scrollIntoView({ block: 'center', behavior: 'smooth' });
        this.element(port).focus({ preventScroll: true });
    },

    /** Goes to the other end; if it is elsewhere, opens its place on side B. */
    jump() {
        const { port, place } = this.far;
        if (this.element(port)) return this.show(port);
        this._jumpTo = port;
        this.$wire.set('b', place);
    },

    visibleCables() {
        if (this.showAll) return this.cables;
        if (this.port !== null) return this.cable ? [this.cable] : [];
        if (this.device === null) return [];
        const panel = this.$root.querySelector(`[data-device="${this.device}"]`);
        return this.cables.filter((c) => c.ends.some((e) => panel?.querySelector(`[data-port="${e.port}"]`)));
    },

    draw() {
        const svg = this.$refs.lines;
        if (!svg) return;
        const origin = svg.getBoundingClientRect();
        const box = (port) => this.element(port)?.getBoundingClientRect();
        // Lines leave from the edge facing the other port, so that the
        // names of the two ports stay readable.
        const edge = (r, down) => [r.x + r.width / 2 - origin.x, (down ? r.bottom : r.top) - origin.y];

        const lines = [];
        for (const cable of this.visibleCables()) {
            const [a, b] = cable.ends.map((e) => box(e.port));
            if (!a || !b) continue; // the other end is in another place
            const fromDown = b.top >= a.top;
            const toDown = a.top >= b.top;
            const from = edge(a, fromDown);
            const to = edge(b, toDown);
            const bend = 16 + Math.abs(to[0] - from[0]) / 8;
            const d = `M${from} C${from[0]},${from[1] + (fromDown ? bend : -bend)} ${to[0]},${to[1] + (toDown ? bend : -bend)} ${to}`;
            // A dark edge keeps white and yellow cables visible on white.
            lines.push(this.path(d, '#334155', 5), this.path(d, cable.color, 3));
        }
        svg.replaceChildren(...lines);
    },

    path(d, color, width) {
        const path = document.createElementNS(SVG, 'path');
        path.setAttribute('d', d);
        path.setAttribute('fill', 'none');
        path.setAttribute('stroke', color);
        path.setAttribute('stroke-width', width);
        path.setAttribute('stroke-linecap', 'round');
        return path;
    },
});
