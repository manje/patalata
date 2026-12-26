import L from 'leaflet';

document.addEventListener('DOMContentLoaded', function () {
    const nameInput = document.getElementById('name');
    const slugInput = document.getElementById('slug');
    if (nameInput && slugInput) {
        let slugEdited = slugInput.value.trim() !== '';
        const slugify = (value) => value
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
        nameInput.addEventListener('input', function () {
            if (!slugEdited) slugInput.value = slugify(nameInput.value);
        });
        slugInput.addEventListener('input', function () {
            slugEdited = slugInput.value.trim() !== '';
        });
    }

    const mapEl = document.getElementById('territory-map');
    if (!mapEl) return;

    const latInput = document.getElementById('centroid_lat');
    const lngInput = document.getElementById('centroid_lng');
    const radiusInput = document.getElementById('radius_km');
    const radiusSlider = document.getElementById('territory-radius-slider');
    const radiusValueLabel = document.getElementById('territory-radius-value');
    const radiusControl = document.getElementById('territory-radius-control');
    const geometryInput = document.getElementById('geometry');
    const circleBtn = document.getElementById('territory-draw-circle');
    const polygonBtn = document.getElementById('territory-draw-polygon');
    const finishBtn = document.getElementById('territory-finish-polygon');
    const clearBtn = document.getElementById('territory-clear-geometry');

    let mode = 'circle';
    let marker = null;
    let circle = null;
    let geometryLayer = null;
    let polygonPoints = [];
    let polyline = null;
    let vertexLayers = [];

    const markerIcon = L.divIcon({
        className: 'territory-marker',
        html: '<span style="display:block;width:14px;height:14px;border-radius:50%;background:#4f46e5;border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.5);"></span>',
        iconSize: [18, 18],
        iconAnchor: [9, 9]
    });

    const latValue = parseFloat(latInput?.value);
    const lngValue = parseFloat(lngInput?.value);
    const hasInitialCenter = Number.isFinite(latValue) && Number.isFinite(lngValue);

    const map = L.map(mapEl).setView(hasInitialCenter ? [latValue, lngValue] : [20, 0], hasInitialCenter ? 9 : 2);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    function parseGeometry() {
        if (!geometryInput || !geometryInput.value.trim()) return null;
        try {
            const parsed = JSON.parse(geometryInput.value);
            if (!parsed || !['Polygon', 'MultiPolygon'].includes(parsed.type)) return null;
            return parsed;
        } catch (e) {
            return null;
        }
    }

    function renderGeometry(geometry) {
        if (geometryLayer) {
            map.removeLayer(geometryLayer);
            geometryLayer = null;
        }
        if (!geometry) return;
        geometryLayer = L.geoJSON(geometry, {
            style: { color: '#4f46e5', weight: 2, fillOpacity: 0.15 }
        }).addTo(map);
        try {
            const bounds = geometryLayer.getBounds();
            if (bounds.isValid()) map.fitBounds(bounds.pad(0.15));
        } catch (e) {}
    }

    function clearPolygonLayer() {
        if (geometryLayer) {
            map.removeLayer(geometryLayer);
            geometryLayer = null;
        }
        if (geometryInput) geometryInput.value = '';
        clearTemporaryPolygon();
    }

    function clearCircleLayer() {
        if (marker) {
            map.removeLayer(marker);
            marker = null;
        }
        if (circle) {
            map.removeLayer(circle);
            circle = null;
        }
        if (latInput) latInput.value = '';
        if (lngInput) lngInput.value = '';
        if (radiusInput) radiusInput.value = '';
    }

    function updateCircle() {
        if (circle) {
            map.removeLayer(circle);
            circle = null;
        }
        const radius = parseFloat(radiusInput?.value);
        if (!marker || !Number.isFinite(radius) || radius <= 0) return;
        circle = L.circle(marker.getLatLng(), {
            radius: radius * 1000,
            color: '#4f46e5',
            fillColor: '#4f46e5',
            fillOpacity: 0.12,
            weight: 2
        }).addTo(map);
    }

    function setMarker(lat, lng, updateFields = true) {
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
        if (!marker) {
            marker = L.marker([lat, lng], { draggable: true, icon: markerIcon }).addTo(map);
            marker.on('dragend', function () {
                const p = marker.getLatLng();
                setMarker(p.lat, p.lng);
            });
        } else {
            marker.setLatLng([lat, lng]);
        }
        if (updateFields) {
            if (latInput) latInput.value = lat.toFixed(7);
            if (lngInput) lngInput.value = lng.toFixed(7);
        }
        updateCircle();
    }

    function clearTemporaryPolygon() {
        polygonPoints = [];
        if (polyline) {
            map.removeLayer(polyline);
            polyline = null;
        }
        vertexLayers.forEach(layer => map.removeLayer(layer));
        vertexLayers = [];
        if (finishBtn) finishBtn.disabled = true;
    }

    function redrawTemporaryPolygon() {
        if (polyline) map.removeLayer(polyline);
        if (polygonPoints.length > 1) {
            polyline = L.polyline(polygonPoints, { color: '#f59e0b', weight: 2 }).addTo(map);
        }
        if (finishBtn) finishBtn.disabled = polygonPoints.length < 3;
    }

    function addPolygonPoint(latlng) {
        polygonPoints.push([latlng.lat, latlng.lng]);
        const dot = L.circleMarker(latlng, { radius: 4, color: '#f59e0b', fillOpacity: 1 }).addTo(map);
        vertexLayers.push(dot);
        redrawTemporaryPolygon();
    }

    function applyModeUI() {
        if (radiusControl) radiusControl.style.display = mode === 'circle' ? 'flex' : 'none';
        if (circleBtn) {
            circleBtn.classList.toggle('btn-primary', mode === 'circle');
            circleBtn.classList.toggle('btn-ghost', mode !== 'circle');
        }
        if (polygonBtn) {
            polygonBtn.classList.toggle('btn-primary', mode === 'polygon');
            polygonBtn.classList.toggle('btn-ghost', mode !== 'polygon');
        }
        if (finishBtn) finishBtn.classList.toggle('hidden', mode !== 'polygon');
    }

    function switchToCircle() {
        clearPolygonLayer();
        mode = 'circle';
        applyModeUI();
        if (radiusInput && radiusInput.value === '' && radiusSlider) {
            radiusInput.value = radiusSlider.value;
        }
    }

    function switchToPolygon() {
        clearCircleLayer();
        clearPolygonLayer();
        mode = 'polygon';
        applyModeUI();
    }

    function finishPolygon() {
        if (polygonPoints.length < 3) return;
        const ring = polygonPoints.map(p => [Number(p[1].toFixed(7)), Number(p[0].toFixed(7))]);
        const first = ring[0];
        const last = ring[ring.length - 1];
        if (first[0] !== last[0] || first[1] !== last[1]) ring.push([first[0], first[1]]);
        const geometry = { type: 'Polygon', coordinates: [ring] };
        clearCircleLayer();
        if (geometryInput) geometryInput.value = JSON.stringify(geometry);
        renderGeometry(geometry);
        clearTemporaryPolygon();
        mode = 'polygon';
        applyModeUI();
    }

    map.on('click', function (e) {
        if (mode === 'polygon') {
            addPolygonPoint(e.latlng);
        } else {
            if (geometryInput && geometryInput.value.trim() !== '') {
                clearPolygonLayer();
            }
            if (radiusInput && radiusInput.value === '' && radiusSlider) {
                radiusInput.value = radiusSlider.value;
            }
            setMarker(e.latlng.lat, e.latlng.lng);
        }
    });

    if (circleBtn) circleBtn.addEventListener('click', switchToCircle);
    if (polygonBtn) polygonBtn.addEventListener('click', switchToPolygon);
    if (finishBtn) finishBtn.addEventListener('click', finishPolygon);
    if (clearBtn) clearBtn.addEventListener('click', function () {
        clearPolygonLayer();
        clearCircleLayer();
        clearTemporaryPolygon();
        mode = 'circle';
        applyModeUI();
    });

    if (radiusSlider) radiusSlider.addEventListener('input', function () {
        if (radiusInput) radiusInput.value = radiusSlider.value;
        if (radiusValueLabel) radiusValueLabel.textContent = radiusSlider.value;
        if (mode === 'circle') updateCircle();
    });
    if (latInput) latInput.addEventListener('change', function () {
        const lat = parseFloat(latInput.value), lng = parseFloat(lngInput?.value);
        if (Number.isFinite(lat) && Number.isFinite(lng)) setMarker(lat, lng, false);
    });
    if (lngInput) lngInput.addEventListener('change', function () {
        const lat = parseFloat(latInput?.value), lng = parseFloat(lngInput.value);
        if (Number.isFinite(lat) && Number.isFinite(lng)) setMarker(lat, lng, false);
    });

    if (radiusSlider) {
        if (radiusInput && radiusInput.value && radiusSlider.value !== radiusInput.value) {
            radiusSlider.value = Math.min(Number(radiusSlider.max), Math.max(1, Math.round(Number(radiusInput.value))));
        }
        if (radiusValueLabel) radiusValueLabel.textContent = radiusSlider.value;
    }

    const existingGeometry = parseGeometry();
    if (existingGeometry) {
        mode = 'polygon';
        applyModeUI();
        clearCircleLayer();
        renderGeometry(existingGeometry);
    } else {
        mode = 'circle';
        applyModeUI();
        if (hasInitialCenter) setMarker(latValue, lngValue, false);
        if (radiusSlider) {
            if (radiusInput && radiusInput.value === '') radiusInput.value = radiusSlider.value;
            if (radiusValueLabel) radiusValueLabel.textContent = radiusSlider.value;
        }
    }
});
