/**
 * Lanes for the cables of the patching bench, when all of them are shown.
 *
 * Like the cable managers of a real rack: each cable leaves its panel up or
 * down, runs in a lane of its own in the space between two panels and, when
 * the other panel is further away, goes there along a vertical gutter (between
 * the two sides, or at the right edge when everything is in one column).
 *
 * In two steps, because lanes need room: plan() only depends on the order and
 * the horizontal position of things, so that making room does not change it;
 * trace() gives the final lines once the room is there.
 *
 * panels: [{ id, column, left, right, top, bottom }] from the top down.
 * ports: Map of id => { panel, left, right, top, bottom }.
 */
const MARGIN = 6;
/** Two verticals closer than this would look like one. */
const APART = 5;
/** Tallest space the lanes between two panels may take. */
const MAX_ROOM = 160;

const middle = (port) => (port.left + port.right) / 2;

/** Lanes get thinner when there are many, but stay distinguishable. */
const pitch = (lanes) => Math.max(3, Math.min(6, MAX_ROOM / Math.max(1, lanes)));

export const roomFor = (lanes) => (lanes === 0 ? 0 : Math.ceil((lanes - 1) * pitch(lanes) + 2 * MARGIN));

/** Puts each interval in the first lane where it touches no other. */
function assignLanes(items) {
    const lanes = [];
    for (const item of items) {
        let lane = lanes.findIndex((taken) => taken.every(([from, to]) => item.to < from - APART || item.from > to + APART));
        if (lane === -1) lane = lanes.push([]) - 1;
        lanes[lane].push([item.from, item.to]);
        item.lane = lane;
    }
    return lanes.length;
}

export function plan(cables, ports, panels, gutter) {
    const order = new Map();
    const counts = {};
    for (const panel of panels) {
        counts[panel.column] ??= 0;
        order.set(panel.id, { ...panel, index: counts[panel.column]++ });
    }

    // Other ports in the way of a straight line out of the panel.
    const blockers = (port, dir) => {
        const x = middle(port);
        return [...ports.values()].filter((p) => p.panel === port.panel && p !== port && p.left < x && p.right > x && (dir > 0 ? p.top >= port.bottom - 1 : p.bottom <= port.top + 1)).length;
    };
    const gapOf = (port, dir) => {
        const { column, index } = order.get(port.panel);
        return `${column}:${index + (dir > 0 ? 1 : 0)}`;
    };

    const routes = [];
    for (const cable of cables) {
        const ends = cable.ends.map((e) => ports.get(e.port));
        if (ends.some((p) => p === undefined)) continue;
        const [a, b] = ends.map((p) => order.get(p.panel));
        const apart = a.column === b.column ? b.index - a.index : null;

        let dirs;
        if (apart === 0) {
            const cost = (dir) => blockers(ends[0], dir) + blockers(ends[1], dir);
            dirs = cost(-1) < cost(1) ? [-1, -1] : [1, 1];
        } else if (Math.abs(apart ?? 0) === 1) {
            dirs = [apart, -apart];
        } else {
            dirs = ends.map((port, i) => {
                const [up, down] = [blockers(port, -1), blockers(port, 1)];
                if (up !== down) return up < down ? -1 : 1;
                return port.top > ends[1 - i].top ? -1 : 1;
            });
        }
        const sides = ends.map((port, i) => ({ port, dir: dirs[i], gap: gapOf(port, dirs[i]), blocked: blockers(port, dirs[i]) > 0 }));
        routes.push({ cable, sides, direct: sides[0].gap === sides[1].gap });
    }

    // Verticals: cables that go straight down first, as they have no choice.
    const taken = [];
    const straight = (r) => r.direct && r.sides.every((s) => !s.blocked) && Math.abs(middle(r.sides[0].port) - middle(r.sides[1].port)) < 1;
    const clash = (side, x, route) => {
        const [from, to] = side.dir > 0 ? [side.port.bottom, Infinity] : [-Infinity, side.port.top];
        return taken.filter((t) => t.route !== route && Math.abs(t.x - x) < APART
            && (t.gap === side.gap || (t.panel === side.port.panel && t.from < to && t.to > from))).length;
    };
    for (const route of [...routes].sort((p, q) => straight(q) - straight(p))) {
        for (const side of route.sides) {
            const { port } = side;
            const x = middle(port);
            const inside = [0, 5, -5, 10, -10, 15, -15].map((d) => x + d).filter((c) => c > port.left + 3 && c < port.right - 3);
            // Between two columns of ports, so that their names stay readable.
            const between = [port.right + 2, port.left - 2];
            const candidates = side.blocked ? [...between, ...inside] : [...inside, ...between];
            const best = candidates.map((c, i) => ({ c, score: clash(side, c, route) * 100 + i })).sort((p, q) => p.score - q.score)[0].c;
            side.x = best;
            taken.push({ route, x: best, gap: side.gap, panel: port.panel, from: side.dir > 0 ? port.bottom : -Infinity, to: side.dir > 0 ? Infinity : port.top });
        }
    }

    // Horizontals, gap by gap. The order keeps parallel cables from crossing:
    // the one that starts nearest to where they are going turns first.
    const gaps = {};
    const run = (gap, side, x, towards, fromAbove) => {
        if (Math.abs(x - towards) < 1) return null;
        const item = { from: Math.min(x, towards), to: Math.max(x, towards), start: x, right: towards > x, fromAbove };
        (gaps[gap] ??= { items: [], lanes: 0 }).items.push(item);
        return item;
    };
    for (const route of routes) {
        const [a, b] = route.sides;
        if (route.direct) {
            const first = a.dir > 0 ? a : b;
            const last = first === a ? b : a;
            route.run = run(a.gap, first, first.x, last.x, first.dir > 0);
        } else {
            for (const side of route.sides) side.run = run(side.gap, side, side.x, gutter, side.dir > 0);
        }
    }
    for (const gap of Object.values(gaps)) {
        const nearest = (p, q) => Number(q.right) - Number(p.right) || (p.right ? q.start - p.start : p.start - q.start);
        const above = gap.items.filter((i) => i.fromAbove).sort(nearest);
        const below = gap.items.filter((i) => !i.fromAbove).sort(nearest);
        const top = assignLanes(above);
        const bottom = assignLanes(below);
        below.forEach((i) => (i.lane = top + bottom - 1 - i.lane));
        gap.lanes = top + bottom;
    }

    return { routes, gaps, far: routes.filter((r) => !r.direct).length };
}

/**
 * @returns {Map<number, string>} cable id => path data
 */
export function trace({ routes, gaps }, ports, panels, gutter) {
    const columns = {};
    for (const panel of panels) (columns[panel.column] ??= []).push(panel);
    const top = (key) => {
        const [column, index] = key.split(':').map(Number);
        const list = columns[column];
        return index === 0 ? list[0].top - roomFor(gaps[key]?.lanes ?? 0) : list[index - 1].bottom;
    };
    // Half a step between the two sides, whose lanes meet in the gutter.
    const laneY = (side, item) => top(side.gap) + MARGIN + (item?.lane ?? 0) * pitch(gaps[side.gap]?.lanes ?? 1) + (side.gap.startsWith('1:') ? 2 : 0);

    const far = routes.filter((r) => !r.direct).map((route) => {
        const ys = route.sides.map((s) => laneY(s, s.run));
        return { route, ys, from: Math.min(...ys), to: Math.max(...ys) };
    });
    const width = gutter.right - gutter.left;
    const lanes = assignLanes(far.sort((a, b) => a.to - a.from - (b.to - b.from)));
    const step = Math.min(6, width / (lanes + 1));

    const exit = (side) => {
        const port = ports.get(side.id);
        const edge = side.dir > 0 ? port.bottom : port.top;
        if (side.x > port.left && side.x < port.right) return [[side.x, edge]];
        const jog = edge + 1.5 * side.dir;
        return [[middle(port), edge], [middle(port), jog], [side.x, jog]];
    };
    const lines = new Map();
    const add = (route, between) => {
        const [a, b] = route.sides.map(exit);
        lines.set(route.cable.id, rounded([...a, ...between, ...b.reverse()]));
    };
    for (const route of routes) {
        route.sides.forEach((side, i) => (side.id = route.cable.ends[i].port));
        if (!route.direct) continue;
        const [a, b] = route.sides;
        const y = laneY(a, route.run);
        add(route, route.run ? [[a.x, y], [b.x, y]] : []);
    }
    for (const { route, ys, lane } of far) {
        const x = gutter.left + (width - (lanes - 1) * step) / 2 + lane * step;
        add(route, [[route.sides[0].x, ys[0]], [x, ys[0]], [x, ys[1]], [route.sides[1].x, ys[1]]]);
    }
    return lines;
}

/** Right-angled line with its corners rounded off. */
function rounded(points) {
    let d = `M${points[0]}`;
    for (let i = 1; i < points.length - 1; i++) {
        const [before, at, after] = [points[i - 1], points[i], points[i + 1]];
        const towards = (to) => {
            const length = Math.hypot(to[0] - at[0], to[1] - at[1]);
            const r = length === 0 ? 0 : Math.min(4, length / 2) / length;
            return [at[0] + (to[0] - at[0]) * r, at[1] + (to[1] - at[1]) * r];
        };
        d += ` L${towards(before)} Q${at} ${towards(after)}`;
    }
    return `${d} L${points.at(-1)}`;
}
