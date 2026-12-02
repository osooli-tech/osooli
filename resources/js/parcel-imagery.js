// A parcel's satellite picture year by year (Esri Wayback). Nothing loads
// until the reader asks: the server picks one release per year, and each
// year is drawn here from Esri's tiles onto a canvas, with the parcel's
// boundary and a 5 m band around it on top. Images are never stored.

const TILE = 256;
const BAND_M = 5;
const MARGIN_M = 18;

function lngLatToPx(lng, lat, z) {
    const n = TILE * 2 ** z;
    const s = Math.sin((lat * Math.PI) / 180);
    return [((lng + 180) / 360) * n, (0.5 - Math.log((1 + s) / (1 - s)) / (4 * Math.PI)) * n];
}

// Metres per pixel at this latitude and zoom.
function resolution(lat, z) {
    return (156543.03392 * Math.cos((lat * Math.PI) / 180)) / 2 ** z;
}

function rings(geometry) {
    if (! geometry) return [];
    if (geometry.type === 'Polygon') return [geometry.coordinates[0]];
    if (geometry.type === 'MultiPolygon') return geometry.coordinates.map((p) => p[0]);
    return [];
}

function loadImage(url) {
    return new Promise((resolve) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = url;
    });
}

// The frame every year shares: the parcel's box plus a margin, in pixels.
function frameOf(geometry, zoom) {
    const pts = rings(geometry).flat();
    const lat = pts.reduce((a, p) => a + p[1], 0) / pts.length;
    const pad = MARGIN_M / resolution(lat, zoom);
    const px = pts.map(([lng, la]) => lngLatToPx(lng, la, zoom));
    const xs = px.map((p) => p[0]);
    const ys = px.map((p) => p[1]);
    return {
        x0: Math.min(...xs) - pad, y0: Math.min(...ys) - pad,
        x1: Math.max(...xs) + pad, y1: Math.max(...ys) + pad,
        band: BAND_M / resolution(lat, zoom),
        rings: rings(geometry).map((r) => r.map(([lng, la]) => lngLatToPx(lng, la, zoom))),
    };
}

async function drawYear(canvas, template, zoom, frame) {
    const w = Math.round(frame.x1 - frame.x0);
    const h = Math.round(frame.y1 - frame.y0);
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#1f2933';
    ctx.fillRect(0, 0, w, h);

    const jobs = [];
    for (let ty = Math.floor(frame.y0 / TILE); ty <= Math.floor(frame.y1 / TILE); ty++) {
        for (let tx = Math.floor(frame.x0 / TILE); tx <= Math.floor(frame.x1 / TILE); tx++) {
            const url = template.replace('{z}', zoom).replace('{y}', ty).replace('{x}', tx);
            jobs.push(loadImage(url).then((img) => img && ctx.drawImage(img, tx * TILE - frame.x0, ty * TILE - frame.y0)));
        }
    }
    await Promise.all(jobs);

    // The 5 m band: a wide translucent stroke centred on the boundary.
    ctx.lineJoin = 'round';
    frame.rings.forEach((ring) => {
        ctx.beginPath();
        ring.forEach(([x, y], i) => (i ? ctx.lineTo(x - frame.x0, y - frame.y0) : ctx.moveTo(x - frame.x0, y - frame.y0)));
        ctx.closePath();
        ctx.strokeStyle = 'rgba(255, 224, 143, 0.28)';
        ctx.lineWidth = frame.band * 2;
        ctx.stroke();
        ctx.strokeStyle = '#ffe08f';
        ctx.lineWidth = Math.max(2, w / 260);
        ctx.stroke();
    });
}

window.parcelImagery = function parcelImagery({ geometry, url }) {
    return {
        range: 5,
        loading: false,
        error: '',
        years: [],
        enlarged: null,
        compareA: null,
        compareB: null,
        split: 50,

        async load() {
            this.loading = true;
            this.error = '';
            this.years = [];
            try {
                const res = await fetch(`${url}?years=${this.range}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const data = await res.json();
                if (! res.ok) throw new Error(data.message || res.statusText);
                this.years = data.years;
                this.compareA = this.years[0]?.year ?? null;
                this.compareB = this.years[this.years.length - 1]?.year ?? null;
                await this.$nextTick();
                await Promise.all(this.years.map((y) => this.draw(this.$root.querySelector(`canvas[data-year="${y.year}"]`), y)));
                await this.drawCompare();
            } catch (e) {
                this.error = e.message || String(e);
            } finally {
                this.loading = false;
            }
        },

        // Each year at its own zoom; the frame covers the same ground, so pictures line up.
        draw(canvas, y) {
            return drawYear(canvas, y.tiles, y.zoom, frameOf(geometry, y.zoom));
        },

        yearOf(year) {
            return this.years.find((y) => y.year === Number(year));
        },

        async drawCompare() {
            const a = this.yearOf(this.compareA);
            const b = this.yearOf(this.compareB);
            if (! a || ! b || ! this.$refs.compareA) return;
            await Promise.all([
                this.draw(this.$refs.compareA, a),
                this.draw(this.$refs.compareB, b),
            ]);
        },

        async enlarge(year) {
            this.enlarged = year;
            await this.$nextTick();
            await this.draw(this.$refs.enlarged, this.yearOf(year));
        },
    };
};
