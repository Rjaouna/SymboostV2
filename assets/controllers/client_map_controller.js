import { Controller } from '@hotwired/stimulus';
import { renderErrorState } from '../lib/error_state.js';

let openLayersPromise;

function loadOpenLayers(url) {
    if (window.ol) {
        return Promise.resolve(window.ol);
    }

    if (!openLayersPromise) {
        openLayersPromise = new Promise((resolve, reject) => {
            const runtimeUrl = new URL(url, window.location.href).href;
            let script = document.querySelector('script[data-openlayers-runtime]');

            if (script && (script.src !== runtimeUrl || script.dataset.openlayersFailed === 'true')) {
                script.remove();
                script = null;
            }

            const shouldAppendScript = !script;

            const handleLoad = () => {
                if (window.ol) {
                    script.dataset.openlayersLoaded = 'true';
                    resolve(window.ol);
                    return;
                }

                reject(new Error("OpenLayers ne s'est pas initialisé."));
            };

            const handleError = () => {
                script.dataset.openlayersFailed = 'true';
                reject(new Error("OpenLayers n'a pas pu être chargé."));
            };

            if (!script) {
                script = document.createElement('script');
                script.src = url;
                script.async = true;
                script.dataset.openlayersRuntime = 'true';
            }

            script.addEventListener('load', handleLoad, { once: true });
            script.addEventListener('error', handleError, { once: true });

            if (shouldAppendScript) {
                document.head.appendChild(script);
            } else if (script.dataset.openlayersLoaded === 'true') {
                handleLoad();
            }
        }).catch((error) => {
            openLayersPromise = undefined;
            throw error;
        });
    }

    return openLayersPromise;
}

export default class extends Controller {
    static targets = ['canvas', 'popup', 'content'];

    static values = {
        clients: Array,
        libraryUrl: String,
        userLatitude: Number,
        userLongitude: Number,
    };

    connect() {
        this.isConnected = true;
        this.handleBeforeCache = () => this.teardownMap();
        document.addEventListener('turbo:before-cache', this.handleBeforeCache, { once: true });
        this.initializeMap();
    }

    disconnect() {
        this.isConnected = false;
        document.removeEventListener('turbo:before-cache', this.handleBeforeCache);
        this.teardownMap();
    }

    async initializeMap() {
        if (this.map) {
            return;
        }

        try {
            await this.loadMap();
        } catch (error) {
            if (!this.isConnected) {
                return;
            }

            console.error(error);
            renderErrorState(this.canvasTarget, error, {
                variant: 'block',
                fallback: 'La carte est temporairement indisponible.',
                onRetry: () => this.loadMap(),
            });
        }
    }

    async loadMap() {
        if (this.map) return;
        const ol = await loadOpenLayers(this.libraryUrlValue);
        if (!this.isConnected || !this.canvasTarget.isConnected || this.map) return;
        this.canvasTarget.replaceChildren();
        this.buildMap(ol);
    }

    buildMap(ol) {
        this.map = new ol.Map({
            target: this.canvasTarget,
            layers: [
                new ol.layer.Tile({
                    source: new ol.source.OSM(),
                }),
            ],
            view: new ol.View({
                center: ol.proj.fromLonLat([2.3522, 48.8566]),
                zoom: 5,
            }),
        });

        this.popupOverlay = new ol.Overlay({
            element: this.popupTarget,
            positioning: 'bottom-center',
            offset: [0, -28],
            autoPan: {
                margin: 16,
                animation: { duration: 150 },
            },
            stopEvent: true,
        });
        this.map.addOverlay(this.popupOverlay);

        const clientPositions = this.clientsValue
            .map((client) => this.addClientMarker(ol, client))
            .filter(Boolean);

        if (clientPositions.length === 1) {
            this.map.getView().setCenter(clientPositions[0]);
            this.map.getView().setZoom(14);
        } else if (clientPositions.length > 1) {
            this.map.getView().fit(ol.extent.boundingExtent(clientPositions), {
                padding: [48, 48, 48, 48],
                maxZoom: 14,
            });
        }

        if (this.hasUserLatitudeValue && this.hasUserLongitudeValue) {
            this.addUserMarker(ol);
        }
    }

    addClientMarker(ol, client) {
        const latitude = Number(client.latitude);
        const longitude = Number(client.longitude);

        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
            return null;
        }

        const element = document.createElement('button');
        element.type = 'button';
        element.className = 'marker-icon bi bi-geo-alt-fill';
        element.setAttribute('aria-label', 'Afficher ' + client.name);

        const marker = new ol.Overlay({
            position: ol.proj.fromLonLat([longitude, latitude]),
            positioning: 'center-center',
            element,
            stopEvent: false,
        });
        this.map.addOverlay(marker);

        element.addEventListener('click', () => {
            this.renderPopup(client.name, client.address, latitude, longitude);
            this.popupTarget.hidden = false;
            this.popupOverlay.setPosition(marker.getPosition());
        });

        return marker.getPosition();
    }

    addUserMarker(ol) {
        const element = document.createElement('button');
        element.type = 'button';
        element.className = 'marker-icon bi bi-person-circle';
        element.setAttribute('aria-label', 'Afficher ma position');

        const marker = new ol.Overlay({
            position: ol.proj.fromLonLat([this.userLongitudeValue, this.userLatitudeValue]),
            positioning: 'center-center',
            element,
            stopEvent: false,
        });
        this.map.addOverlay(marker);

        element.addEventListener('click', () => {
            this.renderPopup('Ma position');
            this.popupTarget.hidden = false;
            this.popupOverlay.setPosition(marker.getPosition());
        });
    }

    renderPopup(name, address = '', latitude = null, longitude = null) {
        const title = document.createElement('strong');
        title.textContent = name;
        this.contentTarget.replaceChildren(title);

        if (address) {
            this.contentTarget.append(document.createElement('br'), document.createTextNode(address));
        }

        if (latitude !== null && longitude !== null) {
            const link = document.createElement('a');
            link.href = 'https://waze.com/ul?ll='
                + encodeURIComponent(latitude + ',' + longitude)
                + '&navigate=yes';
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.textContent = 'Naviguer avec Waze';
            this.contentTarget.append(document.createElement('br'), link);
        }
    }

    closePopup(event) {
        event.preventDefault();
        this.popupOverlay?.setPosition(undefined);
        this.popupTarget.hidden = true;
    }

    async toggleFullscreen() {
        if (document.fullscreenElement === this.element) {
            await document.exitFullscreen?.();
            return;
        }

        await this.element.requestFullscreen?.();
        window.setTimeout(() => this.map?.updateSize(), 150);
    }

    teardownMap() {
        if (this.map) {
            this.map.setTarget(null);
            this.map = undefined;
            this.popupOverlay = undefined;
        }

        if (this.hasCanvasTarget) {
            this.canvasTarget.replaceChildren();
        }
    }
}
