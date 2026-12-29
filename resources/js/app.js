import './bootstrap';
import './date-picker';
import ApexCharts from 'apexcharts';
import Swal from 'sweetalert2';
import { uploadImport } from './import-upload';

window.ApexCharts = ApexCharts;
window.Swal = Swal;

// ── Dashboard import wizard — called from resources/views/livewire/imports/import-wizard.blade.php ─
window.uploadImport = uploadImport;

// ── Toast notifications (dispatched from Livewire via $this->dispatch('toast')) ─
window.addEventListener('toast', (e) => {
    const { type, message } = e.detail;

    const iconMap = { success: 'success', error: 'error', warning: 'warning', info: 'info' };

    Swal.fire({
        icon: iconMap[type] ?? 'info',
        title: message,
        showConfirmButton: false,
        timer: type === 'warning' ? 9000 : 3000,
        timerProgressBar: true,
        customClass: { popup: 'swal-toast-popup' },
    });
});

// ── Report language (any link marked data-report-language) ────────────────────
// Printing asks first whether the report should be in Arabic or English; the
// choice travels as ?lang= and applies to that report only. Delegated from
// the document so links Livewire renders later are covered too.
document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-report-language]');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0) {
        return;
    }

    event.preventDefault();
    const text = window.reportLanguageText ?? {};

    Swal.fire({
        title: text.title ?? 'Report language',
        icon: 'question',
        showDenyButton: true,
        showCancelButton: true,
        confirmButtonText: text.arabic ?? 'العربية',
        denyButtonText: text.english ?? 'English',
        cancelButtonText: text.cancel ?? 'Cancel',
        confirmButtonColor: '#006c4e',
        denyButtonColor: '#002444',
    }).then((result) => {
        if (result.isDismissed) {
            return;
        }

        const url = new URL(link.href, window.location.origin);
        url.searchParams.set('lang', result.isConfirmed ? 'ar' : 'en');
        downloadReport(url.toString());
    });
});

// The portal's own report link: no question first, the same wait shown.
document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-report-download]');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0) {
        return;
    }

    event.preventDefault();
    downloadReport(link.href);
});

// A report takes seconds to draw. Fetch it with a notice on screen, then save
// it; anything that is not a PDF (a redirect, an error) opens as a normal page.
async function downloadReport(url) {
    const text = window.reportLanguageText ?? {};
    Swal.fire({
        title: text.preparing ?? '…',
        text: text.wait ?? '',
        allowOutsideClick: false,
        showConfirmButton: false,
        didOpen: () => Swal.showLoading(),
    });

    try {
        const response = await fetch(url, { credentials: 'same-origin' });
        if (!response.ok || !(response.headers.get('Content-Type') ?? '').includes('pdf')) {
            throw new Error('not a report');
        }

        const disposition = response.headers.get('Content-Disposition') ?? '';
        const encoded = disposition.match(/filename\*=utf-8''([^;]+)/i)?.[1];
        const link = document.createElement('a');
        link.href = URL.createObjectURL(await response.blob());
        link.download = encoded ? decodeURIComponent(encoded) : (disposition.match(/filename="?([^";]+)/i)?.[1] ?? 'report.pdf');
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 60000);
        Swal.close();
    } catch {
        Swal.close();
        window.location.href = url;
    }
}

// ── Notification sound (dispatched from NotificationBell when unread count rises) ─
window.addEventListener('play-notification-sound', () => {
    new Audio('/sounds/notification.wav').play().catch(() => {
        // Autoplay can be blocked before the visitor's first interaction with
        // the page — missing the chime once is harmless, so this is silent.
    });
});

// ── SweetAlert2 delete confirmation — called from Blade via onclick ───────────
window.confirmDeleteRole = function (roleId, roleName, confirmText, cancelText, titleText) {
    Swal.fire({
        title: titleText,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#6b7280',
        confirmButtonText: confirmText,
        cancelButtonText: cancelText,
        reverseButtons: true,
    }).then((result) => {
        if (result.isConfirmed) {
            window.Livewire.dispatch('deleteRole', { roleId });
        }
    });
};

// ── Mapbox loader ──────────────────────────────────────────────────────────
// mapbox-gl comes from the CDN, not the Vite bundle, because it cannot be
// bundled with the app's WebWorker setup. Loaded via JS rather than a <script>
// tag: a static tag — even deferred — blocks DOMContentLoaded until it
// resolves, and on a network that cannot reach api.mapbox.com that is a
// multi-second stall on every single page before Alpine or Livewire can start.
// This way the rest of the page runs immediately; only the map itself waits.
let mapboxLoading = null;

window.loadMapbox = function loadMapbox() {
    if (window.mapboxgl) {
        return Promise.resolve(window.mapboxgl);
    }
    if (mapboxLoading) {
        return mapboxLoading;
    }

    const css = document.createElement('link');
    css.rel = 'stylesheet';
    css.href = 'https://api.mapbox.com/mapbox-gl-js/v3.3.0/mapbox-gl.css';
    document.head.appendChild(css);

    mapboxLoading = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://api.mapbox.com/mapbox-gl-js/v3.3.0/mapbox-gl.js';
        script.onload = () => {
            // Without this, Mapbox GL draws Arabic as isolated letters in
            // reverse order. Set here, once, so every map on the site —
            // the dashboard, the owners page, the polygon and boundary
            // editors — shapes Arabic labels properly.
            if (window.mapboxgl.getRTLTextPluginStatus() === 'unavailable') {
                window.mapboxgl.setRTLTextPlugin(
                    'https://api.mapbox.com/mapbox-gl-js/plugins/mapbox-gl-rtl-text/v0.3.0/mapbox-gl-rtl-text.js',
                    null,
                    true
                );
            }
            resolve(window.mapboxgl);
        };
        script.onerror = () => reject(new Error('mapbox-gl failed to load'));
        document.head.appendChild(script);
    });

    return mapboxLoading;
};

// ── Basemap labels ─────────────────────────────────────────────────────────
// The basemap writes places and streets in English first; in the Arabic
// interface they read in Arabic, wherever the map has the name.
window.sakukiMapLabels = function sakukiMapLabels(map) {
    if (document.documentElement.lang !== 'ar') {
        return;
    }

    map.on('style.load', () => {
        map.getStyle().layers.forEach((layer) => {
            if (layer.type === 'symbol' && JSON.stringify(layer.layout?.['text-field'] ?? '').includes('name_en')) {
                map.setLayoutProperty(layer.id, 'text-field', ['coalesce', ['get', 'name_ar'], ['get', 'name']]);
            }
        });
    });
};

// ── Parcel pins ────────────────────────────────────────────────────────────
// Seen from the whole city a small parcel is under a pixel, and Mapbox leaves
// it out. A numbered pin stands for it on every map until its shape is legible.
window.sakukiPinPoints = function sakukiPinPoints(features) {
    const centreOf = (geometry) => {
        const points = geometry.coordinates.flat(geometry.type === 'MultiPolygon' ? 2 : 1);
        const middle = (axis) => {
            const values = points.map((point) => point[axis]);
            return (Math.min(...values) + Math.max(...values)) / 2;
        };
        return [middle(0), middle(1)];
    };

    return {
        type: 'FeatureCollection',
        features: features
            .filter((feature) => feature.geometry?.coordinates?.length)
            .map((feature) => ({ ...feature, geometry: { type: 'Point', coordinates: centreOf(feature.geometry) } })),
    };
};

// The number sits above the pin, then moves onto the shape as the pin fades.
window.sakukiParcelPins = function sakukiParcelPins(map, { source, pins, labels, colour, number, labelPaint = {} }) {
    const fade = ['interpolate', ['linear'], ['zoom'], 15, 1, 16.5, 0];

    map.addLayer({
        id: pins,
        type: 'circle',
        source,
        maxzoom: 16.5,
        paint: {
            'circle-color': colour,
            'circle-radius': ['interpolate', ['linear'], ['zoom'], 5, 7, 9, 9, 15, 7, 16.5, 3],
            'circle-stroke-color': '#ffffff',
            'circle-stroke-width': 2.5,
            'circle-opacity': fade,
            'circle-stroke-opacity': fade,
        },
    });
    map.addLayer({
        id: labels,
        type: 'symbol',
        source,
        layout: {
            'text-field': ['to-string', ['coalesce', ['get', number], '']],
            'text-size': ['interpolate', ['linear'], ['zoom'], 9, 12, 18, 15],
            'text-font': ['Open Sans Bold', 'Arial Unicode MS Bold'],
            'text-offset': ['interpolate', ['linear'], ['zoom'], 15, ['literal', [0, -1.5]], 16.5, ['literal', [0, 0]]],
        },
        paint: { 'text-color': '#ffffff', 'text-halo-color': '#0b1c30', 'text-halo-width': 2, ...labelPaint },
    });
};

// ── Basemap switch ─────────────────────────────────────────────────────────
// One Mapbox control for every map on the site: flips between the aerial and
// the street background. setStyle() wipes the map's own layers, so each map
// re-adds them from its 'style.load' handler. `street` is a function, so a
// map that follows the light/dark theme gets the right street style.
window.sakukiBasemapToggle = function sakukiBasemapToggle({ street, satellite = 'mapbox://styles/mapbox/satellite-streets-v12', startOnSatellite = false, labels }) {
    let map;
    let button;
    let onSatellite = startOnSatellite;

    const paint = () => {
        const label = onSatellite ? labels.streets : labels.satellite;
        button.title = label;
        button.setAttribute('aria-label', label);
        button.innerHTML = `<span class="material-symbols-outlined" style="font-size:18px;line-height:29px;color:#333;">${onSatellite ? 'map' : 'satellite_alt'}</span>`;
    };

    return {
        onAdd(mapInstance) {
            map = mapInstance;
            const container = document.createElement('div');
            container.className = 'mapboxgl-ctrl mapboxgl-ctrl-group';
            button = document.createElement('button');
            button.type = 'button';
            paint();
            button.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();
                onSatellite = !onSatellite;
                // A full rebuild, not a diff: diffing between these styles
                // fails part-way and can leave the old background showing.
                map.setStyle(onSatellite ? satellite : street(), { diff: false });
                paint();
            });
            container.appendChild(button);
            return container;
        },
        onRemove() {
            button?.parentNode?.remove();
            map = undefined;
        },
        onSatellite: () => onSatellite,
    };
};
