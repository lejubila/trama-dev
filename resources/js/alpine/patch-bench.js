/**
 * Patching bench: which port or device is selected, and the cable lines.
 * The ports are rendered by the server, which also decides what may be
 * connected: here two ports match when their data-kind is the same.
 *
 * canOpenPlaces: the page can show another rack or room beside this one.
 *
 * The cables come from the root element's data-cables attribute, read again
 * after every Livewire update.
 */
import { plan, roomFor, trace } from './cable-routes';

const SVG = 'http://www.w3.org/2000/svg';

/** Pixels the pointer must travel before a click becomes a drag. */
const DRAG_FROM = 6;

/** Remembers on this browser that the cables may overlap. */
const OVERLAP_KEY = 'trama.bench.overlap';

function storedOverlap() {
    try {
        return window.localStorage.getItem(OVERLAP_KEY) === '1';
    } catch {
        return false; // storage blocked
    }
}

export default ({ device: focusDevice = null, canConnect = false, canOpenPlaces = false } = {}) => ({
    cables: [],
    port: null,
    device: null,
    showAll: false,
    /** All the cables: one lane each, or straight from port to port. */
    separate: !storedOverlap(),
    /** Cables shown so far stay on the board, until hidden one by one. */
    keep: false,
    kept: [],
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
        this.$watch('separate', (on) => {
            try {
                window.localStorage.setItem(OVERLAP_KEY, on ? '0' : '1');
            } catch {
                // Not remembered, but it works on this page.
            }
            this.draw();
        });
        this.$watch('keep', (on) => {
            this.kept = on ? this.selectedCables().map((c) => c.id) : [];
            this.draw();
        });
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
            if (this.port !== null && !this.element(this.port)) this.clear();
            else if (this.port !== null) this.portName = this.element(this.port).getAttribute('aria-label');
            this.draw();
        });
    },

    element(port) {
        return this.$root.querySelector(`[data-port="${port}"]`);
    },

    /** A port was clicked: the second free one in a row makes a cable. */
    pick(port) {
        if (this._dropped) return; // the click that ends a drag
        if (this.port === port) return this.hide();
        if (this.origin !== null && this.free(port)) return this.$wire.connect(this.origin, port);
        this.select(port);
    },

    select(port) {
        this.port = port;
        this.device = null;
        this.portName = this.element(port).getAttribute('aria-label');
        this.remember();
        this.draw();
    },

    pickDevice(device) {
        if (this.device === device) return this.hide();
        this.port = null;
        this.device = device;
        this.remember();
        this.draw();
    },

    remember() {
        if (this.keep) this.kept = [...new Set([...this.kept, ...this.selectedCables().map((c) => c.id)])];
    },

    /** A second click on the same port or device takes its cables off. */
    hide() {
        const gone = this.selectedCables().map((c) => c.id);
        this.kept = this.kept.filter((id) => !gone.includes(id));
        this.clear();
    },

    clear() {
        this.port = null;
        this.device = null;
        this.draw();
    },

    free(port) {
        return !this.cables.some((c) => c.ends.some((e) => e.port === port));
    },

    /** Free port waiting for the other end of a new cable. */
    get origin() {
        return canConnect && this.port !== null && this.free(this.port) ? this.port : null;
    },

    /** Ports that do not suit the one waiting for its other end. */
    dimmed(el) {
        if (this.origin === null) return false;
        const port = Number(el.dataset.port);
        return port !== this.origin && (!this.free(port) || el.dataset.kind !== this.element(this.origin)?.dataset.kind);
    },

    // Dragging is for mouse and pen. With a finger it would fight with
    // scrolling the page, so there the two ports are tapped one by one.
    grab(event) {
        const port = Number(event.target.closest('[data-port]')?.dataset.port);
        if (!canConnect || !port || event.pointerType === 'touch' || event.button !== 0 || !this.free(port)) return;
        this._drag = { port, x: event.clientX, y: event.clientY, moving: false };
    },

    drag(event) {
        const drag = this._drag;
        if (!drag) return;
        if (!drag.moving && Math.hypot(event.clientX - drag.x, event.clientY - drag.y) < DRAG_FROM) return;
        if (!drag.moving) this.select(drag.port);
        Object.assign(drag, { moving: true, x: event.clientX, y: event.clientY });
        this.draw();
    },

    drop(event) {
        const drag = this._drag;
        this._drag = null;
        if (!drag?.moving) return;
        this.draw();
        if (!event) return;

        this._dropped = true;
        setTimeout(() => (this._dropped = false));
        const port = Number(document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-port]')?.dataset.port);
        if (!port || port === drag.port) return;
        if (this.free(port)) this.$wire.connect(drag.port, port);
        else this.select(port); // shows which cable is in the way
    },

    /** Arrow keys move between ports as they are laid out on screen. */
    walk(event) {
        const from = event.target.closest('[data-port]');
        const step = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
        if (!from || !step) return;
        event.preventDefault();

        const at = (el) => {
            const r = el.getBoundingClientRect();
            return [r.x + r.width / 2, r.y + r.height / 2];
        };
        const [x, y] = at(from);
        let best = null;
        for (const el of this.$root.querySelectorAll('[data-port]')) {
            const [dx, dy] = [at(el)[0] - x, at(el)[1] - y];
            const along = dx * step[0] + dy * step[1];
            const across = Math.abs(step[0] ? dy : dx);
            // Sideways stays on the row; up and down takes the nearest one.
            if (along < 5 || (step[0] && across > 5)) continue;
            const score = along + across * 2;
            if (!best || score < best.score) best = { el, score };
        }
        best?.el.focus();
    },

    get cable() {
        return this.cables.find((c) => c.ends.some((e) => e.port === this.port)) ?? null;
    },

    /** The other end of the selected cable. */
    get far() {
        return this.cable?.ends.find((e) => e.port !== this.port) ?? {};
    },

    get canJump() {
        return this.far.port !== undefined && this.element(this.far.port) !== null;
    },

    /** The cable ends in a rack or room that could be opened beside this one. */
    get elsewhere() {
        return canOpenPlaces && Boolean(this.far.place) && !this.canJump;
    },

    get cableText() {
        const c = this.cable;
        return c ? [c.type, c.label, c.length && `${c.length} m`].filter(Boolean).join(' · ') : '';
    },

    show(port) {
        this.select(port);
        this.element(port).scrollIntoView({ block: 'center', behavior: 'smooth' });
        this.element(port).focus({ preventScroll: true });
    },

    jump() {
        this.show(this.far.port);
    },

    /** The port stays selected: its line appears with the other end. */
    openBeside() {
        this.$wire.set('b', this.far.place);
    },

    visibleCables() {
        if (this.showAll) return this.cables;
        const selected = this.selectedCables();
        return this.cables.filter((c) => selected.includes(c) || this.kept.includes(c.id));
    },

    /** Cables of the selected port or device. */
    selectedCables() {
        if (this.port !== null) return this.cable ? [this.cable] : [];
        if (this.device === null) return [];
        const panel = this.$root.querySelector(`[data-device="${this.device}"]`);
        return this.cables.filter((c) => c.ends.some((e) => panel?.querySelector(`[data-port="${e.port}"]`)));
    },

    draw() {
        const svg = this.$refs.lines;
        if (!svg) return;
        // Before measuring: the lanes may move the panels.
        const routes = this.showAll && this.separate ? this.lanes() : this.makeRoom({});
        const origin = svg.getBoundingClientRect();
        const box = (port) => this.element(port)?.getBoundingClientRect();
        // Lines leave from the edge facing the other port, so that the
        // names of the two ports stay readable.
        const edge = (r, down) => [r.x + r.width / 2 - origin.x, (down ? r.bottom : r.top) - origin.y];

        const lines = [];
        const selected = this.selectedCables();
        let cables = this.visibleCables();
        const highlight = this.showAll && selected.length > 0;
        if (highlight) {
            // On top of the others, which fade.
            cables = [...cables].sort((a, b) => selected.includes(a) - selected.includes(b));
        }
        for (const cable of cables) {
            const [a, b] = cable.ends.map((e) => box(e.port));
            if (!a || !b) continue; // the other end is in another place
            const d = routes ? routes.get(cable.id) : this.curve(a, b, edge);
            if (!d) continue;
            const faded = highlight && !selected.includes(cable);
            // A dark edge keeps white and yellow cables visible on white.
            lines.push(this.path(d, '#334155', routes ? 4 : 5, faded), this.path(d, cable.color, routes ? 2.5 : 3, faded));
        }
        if (this._drag?.moving) {
            const a = box(this._drag.port);
            const to = [this._drag.x - origin.x, this._drag.y - origin.y];
            lines.push(this.path(`M${edge(a, this._drag.y > a.top)} L${to}`, '#4F46E5', 3));
        }
        svg.replaceChildren(...lines);
    },

    curve(a, b, edge) {
        const fromDown = b.top >= a.top;
        const toDown = a.top >= b.top;
        const from = edge(a, fromDown);
        const to = edge(b, toDown);
        const bend = 16 + Math.abs(to[0] - from[0]) / 8;
        return `M${from} C${from[0]},${from[1] + (fromDown ? bend : -bend)} ${to[0]},${to[1] + (toDown ? bend : -bend)} ${to}`;
    },

    /** Devices and ports as they are on screen, relative to the lines. */
    measure() {
        const origin = this.$refs.lines.getBoundingClientRect();
        const rect = (el) => {
            const r = el.getBoundingClientRect();
            return { left: r.left - origin.left, right: r.right - origin.left, top: r.top - origin.top, bottom: r.bottom - origin.top };
        };
        const panels = [];
        const ports = new Map();
        const groups = [...this.$refs.grid.children];
        const beside = groups.length > 1 && rect(groups[1]).left >= rect(groups[0]).right;
        groups.forEach((group, i) => group.querySelectorAll('[data-device]').forEach((el) => {
            const id = panels.push({ id: panels.length, el, column: beside ? i : 0, ...rect(el) }) - 1;
            el.querySelectorAll('[data-port]').forEach((p) => ports.set(Number(p.dataset.port), { panel: id, ...rect(p) }));
        }));
        // Where cables to a device further away go up and down.
        const gutter = beside
            ? { left: rect(groups[0]).right, right: rect(groups[1]).left }
            : { left: Math.max(0, ...groups.map((g) => rect(g).right)), right: origin.width };
        return { panels, ports, gutter, beside };
    },

    /** Every cable in a lane of its own: cable id => path data. */
    lanes() {
        const first = this.measure();
        // Counted before drawing, or making room would change the count.
        const far = plan(this.cables, first.ports, first.panels, 0).far;
        const most = first.beside ? 96 : Math.min(96, this.$refs.grid.clientWidth * 0.12);
        this.makeRoom({ gutter: far === 0 ? 0 : Math.min(most, Math.max(24, far * 5 + 8)), beside: first.beside });

        const wide = this.measure();
        const routes = plan(this.cables, wide.ports, wide.panels, wide.gutter.left);
        const rows = {};
        for (const { el, column } of wide.panels) (rows[column] ??= []).push(el);
        for (const [column, els] of Object.entries(rows)) {
            els.forEach((el, i) => this.space(el, 'marginTop', Math.max(i === 0 ? 0 : 12, roomFor(routes.gaps[`${column}:${i}`]?.lanes ?? 0))));
            this.space(els.at(-1), 'marginBottom', roomFor(routes.gaps[`${column}:${els.length}`]?.lanes ?? 0));
        }

        const last = this.measure();
        return trace(routes, last.ports, last.panels, last.gutter);
    },

    space(el, property, px) {
        const value = px === 0 ? '' : `${px}px`;
        if (el.style[property] !== value) el.style[property] = value;
    },

    /** Width of the gutter; without it, back to the layout of the page. */
    makeRoom({ gutter = 0, beside = false }) {
        const grid = this.$refs.grid;
        this.space(grid, 'columnGap', beside ? gutter : 0);
        this.space(grid, 'paddingRight', beside ? 0 : gutter);
        if (!this.showAll || !this.separate) {
            grid.querySelectorAll('[data-device]').forEach((el) => {
                this.space(el, 'marginTop', 0);
                this.space(el, 'marginBottom', 0);
            });
        }
        return null;
    },

    path(d, color, width, faded = false) {
        const path = document.createElementNS(SVG, 'path');
        path.setAttribute('d', d);
        path.setAttribute('fill', 'none');
        path.setAttribute('stroke', color);
        path.setAttribute('stroke-width', width);
        path.setAttribute('stroke-linecap', 'round');
        if (faded) path.setAttribute('opacity', 0.15);
        return path;
    },
});
