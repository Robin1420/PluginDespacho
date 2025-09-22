jQuery(document).ready(function($) {
    'use strict';
    
    console.log('=== PLUGIN DESPACHOS - JAVASCRIPT INICIADO ===');
    
    // Variables globales
    let map, marker;
    let currentLocation = null;
    let currentSuggestions = [];
    let selectedSuggestionIndex = -1;
    let searchTimeout;
    
    // === FUNCIONALIDAD DE UBIGEO Y CAMPOS DE ENVÍO ===
    
    // Función para inicializar campos según ubicación
    function initializeFields() {
        console.log('=== INICIALIZANDO CAMPOS ===');
        
        // Obtener valores considerando Select2
        let departamento = $('#rt_ubigeo_departamento').val();
        let provincia = $('#rt_ubigeo_provincia').val();
        
        // Si es Select2, obtener el valor seleccionado
        if ($('#rt_ubigeo_departamento').hasClass('select2-hidden-accessible')) {
            departamento = $('#rt_ubigeo_departamento').select2('val');
        }
        if ($('#rt_ubigeo_provincia').hasClass('select2-hidden-accessible')) {
            provincia = $('#rt_ubigeo_provincia').select2('val');
        }
        
        console.log('Departamento inicial ID:', departamento);
        console.log('Provincia inicial ID:', provincia);
        
        // Lógica de mostrar/ocultar campos de envío
        if (departamento) {
            // Obtener texto del departamento considerando Select2
            let deptText = $('#rt_ubigeo_departamento option:selected').text().toLowerCase().trim();
            if ($('#rt_ubigeo_departamento').hasClass('select2-hidden-accessible')) {
                const selectedOption = $('#rt_ubigeo_departamento option:selected');
                if (selectedOption.length) {
                    deptText = selectedOption.text().toLowerCase().trim();
                }
            }
            console.log('Departamento seleccionado (texto):', deptText);
            
            if (deptText === 'callao') {
                console.log('Callao seleccionado - Mostrando mapa (no campos de envío)');
                $('#shipping-info-wrapper').hide();
                $('#delivery-map-wrapper').show();
                initializeMapIfNeeded();
            } else if (deptText === 'lima') {
                console.log('Lima seleccionado - Evaluando con provincia');
                toggleFieldsByLocation();
            } else {
                console.log('Departamento ≠ Lima/Callao - Mostrando campos de envío (no mapa)');
                $('#shipping-info-wrapper').show();
                $('#delivery-map-wrapper').hide();
            }
        } else {
            console.log('Inicialización: No hay departamento - Manteniendo oculto');
            $('#shipping-info-wrapper').hide();
            $('#delivery-map-wrapper').hide();
        }
    }
    
    // Función para alternar campos según ubicación (basada en CheckoutCondicionalV.1.php)
    function toggleFieldsByLocation() {
        // Obtener valores considerando Select2
        let departamento = $('#rt_ubigeo_departamento option:selected').text().toLowerCase().trim();
        let provincia = $('#rt_ubigeo_provincia option:selected').text().toLowerCase().trim();
        
        // Si es Select2, obtener el texto seleccionado correctamente
        if ($('#rt_ubigeo_departamento').hasClass('select2-hidden-accessible')) {
            const selectedOption = $('#rt_ubigeo_departamento option:selected');
            if (selectedOption.length) {
                departamento = selectedOption.text().toLowerCase().trim();
            }
        }
        if ($('#rt_ubigeo_provincia').hasClass('select2-hidden-accessible')) {
            const selectedOption = $('#rt_ubigeo_provincia option:selected');
            if (selectedOption.length) {
                provincia = selectedOption.text().toLowerCase().trim();
            }
        }
        
        console.log('Evaluando ubicación - Dept:', departamento, 'Prov:', provincia);
        
        // Aplicar la lógica: campos de envío O mapa, nunca ambos
        if (departamento === 'callao') {
            console.log('Callao seleccionado - Mostrando mapa (no campos de envío)');
            $('#shipping-info-wrapper').hide();
            $('#delivery-map-wrapper').show();
            initializeMapIfNeeded();
        } else if (departamento === 'lima') {
            // Para Lima, verificar provincia
            if (!provincia || provincia === 'seleccione una provincia' || provincia === 'seleccionar provincia' || provincia === '') {
                console.log('Lima sin provincia seleccionada - Mostrando mapa (no campos de envío)');
                $('#shipping-info-wrapper').hide();
                $('#delivery-map-wrapper').show();
                initializeMapIfNeeded();
            } else if (provincia === 'lima') {
                console.log('Lima + Lima - Mostrando mapa (no campos de envío)');
                $('#shipping-info-wrapper').hide();
                $('#delivery-map-wrapper').show();
                initializeMapIfNeeded();
            } else if (provincia === 'callao') {
                console.log('Lima + Callao - Mostrando mapa (no campos de envío)');
                $('#shipping-info-wrapper').hide();
                $('#delivery-map-wrapper').show();
                initializeMapIfNeeded();
            } else {
                console.log('Lima + Provincia ≠ Lima/Callao - Mostrando campos de envío (no mapa)');
                $('#shipping-info-wrapper').show();
                $('#delivery-map-wrapper').hide();
            }
        } else {
            console.log('Departamento ≠ Lima/Callao - Mostrando campos de envío (no mapa)');
            $('#shipping-info-wrapper').show();
            $('#delivery-map-wrapper').hide();
        }
    }
    
    // Función para cargar agencias según empresa seleccionada
    function loadAgencies(empresaId) {
        console.log('Cargando agencias para empresa ID:', empresaId);
        
        if (!empresaId) {
            $('#billing_agencia_envio').html('<option value="" disabled selected>Seleccionar agencia</option>');
            return;
        }
        
        $.ajax({
            url: pluginDespachosAjax.ajaxurl,
            type: 'POST',
            data: {
                action: 'get_agencias_despachos',
                nonce: pluginDespachosAjax.nonce,
                empresa_id: empresaId
            },
            success: function(response) {
                console.log('Agencias cargadas:', response.data);
                
                let options = '<option value="" disabled selected>Seleccionar agencia</option>';
                if (response.data && response.data.length > 0) {
                    response.data.forEach(function(agencia) {
                        options += '<option value="' + agencia.id + '">' + agencia.nombre + '</option>';
                    });
                } else {
                    options += '<option value="" disabled>No hay agencias disponibles</option>';
                }
                
                $('#billing_agencia_envio').html(options);
            },
            error: function(xhr, status, error) {
                console.log('Error cargando agencias:', error);
                $('#billing_agencia_envio').html('<option value="" disabled selected>Error al cargar agencias</option>');
            }
        });
    }
    
    // === FUNCIONALIDAD DEL MAPA ===
    
    // Función para verificar si estamos en el segundo paso del checkout
    function isSecondStepActive() {
        const checkoutSteps = document.querySelectorAll('.woocommerce-checkout-payment, .woocommerce-checkout-review-order');
        return Array.from(checkoutSteps).some(step => {
            const rect = step.getBoundingClientRect();
            return rect.width > 0 && rect.height > 0;
        });
    }
    
    // Función para inicializar el mapa si es necesario
    function initializeMapIfNeeded() {
        if (!map && $('#delivery-map').length && $('#delivery-map-wrapper').is(':visible')) {
            console.log('Inicializando mapa...');
            setTimeout(initMap, 1000);
        }
    }
    
    // Función para inicializar el mapa
    function initMap() {
        const mapContainer = document.getElementById('delivery-map');
        if (!mapContainer) {
            console.error('Contenedor del mapa no encontrado');
            return;
        }

        // Verificar si ya existe un mapa
        if (map) {
            console.log('🗺️ Mapa ya inicializado, omitiendo...');
            return;
        }

        console.log('🗺️ Inicializando mapa...');
        
        // Limpiar el contenedor del mapa antes de inicializar
        mapContainer.innerHTML = '';
        
        // Asegurar que el contenedor tenga dimensiones mínimas
        if (mapContainer.offsetWidth === 0 || mapContainer.offsetHeight === 0) {
            mapContainer.style.width = '100%';
            mapContainer.style.height = '400px';
            mapContainer.style.minHeight = '400px';
            console.log('🔧 Dimensiones forzadas para el contenedor del mapa');
        }
        
        // Crear mapa con configuración optimizada
        map = L.map('delivery-map', {
            center: [-12.0464, -77.0428], // Lima, Perú
            zoom: 13,
            zoomControl: true,
            attributionControl: true,
            dragging: true,
            touchZoom: true,
            doubleClickZoom: true,
            scrollWheelZoom: true,
            boxZoom: true,
            keyboard: true,
            tap: true
        });

        // Agregar capa de OpenStreetMap
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors',
            maxZoom: 19,
            minZoom: 1,
            subdomains: ['a', 'b', 'c']
        }).addTo(map);

        // Agregar controles de zoom personalizados
        L.control.zoom({
            position: 'topright'
        }).addTo(map);

        // Evento de clic en el mapa
        map.on('click', function(e) {
            const lat = e.latlng.lat;
            const lng = e.latlng.lng;
            
            console.log('📍 Clic en el mapa:', lat, lng);
            reverseGeocode(lat, lng);
        });

        // Evento de carga del mapa
        map.whenReady(function() {
            console.log('✅ Mapa completamente cargado y listo');
            
            // Ocultar indicador de carga
            const loadingIndicator = document.getElementById('map-loading');
            if (loadingIndicator) {
                loadingIndicator.classList.add('hidden');
                setTimeout(() => {
                    if (loadingIndicator.parentNode) {
                        loadingIndicator.parentNode.removeChild(loadingIndicator);
                    }
                }, 300);
            }
            
            // Forzar redimensionamiento del mapa
            setTimeout(() => map.invalidateSize(), 100);
            setTimeout(() => map.invalidateSize(), 500);
            setTimeout(() => map.invalidateSize(), 1000);
        });

        console.log('✅ Mapa inicializado correctamente');
    }
    
    // Función para actualizar marcador en el mapa
    function updateMarker(lat, lng, address) {
        if (marker) {
            map.removeLayer(marker);
        }
        
        marker = L.marker([lat, lng], {
            icon: L.divIcon({
                className: 'custom-marker',
                html: '<div style="background: #333; width: 20px; height: 20px; border-radius: 50%; border: 3px solid white; box-shadow: 0 2px 5px rgba(0,0,0,0.3);"></div>',
                iconSize: [20, 20],
                iconAnchor: [10, 10]
            })
        }).addTo(map);

        marker.bindPopup(address).openPopup();
        map.setView([lat, lng], 16);
        
        // Actualizar placeholder del campo de búsqueda
        updateSearchPlaceholderWithRetry(address);
    }
    
    // Función para actualizar el placeholder del campo de búsqueda
    function updateSearchPlaceholder(address) {
        console.log('🔍 Intentando actualizar placeholder con:', address);
        
        const searchInput = document.getElementById('address_search');
        console.log('🔍 Campo de búsqueda encontrado:', searchInput);
        
        if (searchInput) {
            // Guardar el placeholder original si no existe
            if (!searchInput.dataset.originalPlaceholder) {
                searchInput.dataset.originalPlaceholder = searchInput.placeholder;
                console.log('🔍 Placeholder original guardado:', searchInput.placeholder);
            }
            
            // Actualizar el placeholder con la dirección
            searchInput.placeholder = address;
            searchInput.style.fontStyle = 'italic';
            searchInput.style.color = '#666';
            
            console.log('✅ Placeholder actualizado con:', address);
            console.log('🔍 Nuevo placeholder:', searchInput.placeholder);
        } else {
            console.error('❌ No se encontró el campo de búsqueda con ID: address_search');
            
            // Intentar encontrar el campo con diferentes selectores
            const alternativeSelectors = [
                'input[placeholder*="Busca"]',
                'input[placeholder*="dirección"]',
                '.delivery-search-input',
                'input[type="text"]'
            ];
            
            for (let selector of alternativeSelectors) {
                const element = document.querySelector(selector);
                if (element) {
                    console.log('🔍 Campo encontrado con selector:', selector, element);
                    element.placeholder = address;
                    element.style.fontStyle = 'italic';
                    element.style.color = '#666';
                    console.log('✅ Placeholder actualizado con selector alternativo');
                    break;
                }
            }
        }
    }
    
    // Función para actualizar placeholder con retry
    function updateSearchPlaceholderWithRetry(address, maxRetries = 5) {
        let retries = 0;
        
        function tryUpdate() {
            const searchInput = document.getElementById('address_search');
            
            if (searchInput) {
                updateSearchPlaceholderWithRetry(address);
            } else if (retries < maxRetries) {
                retries++;
                console.log(`🔍 Reintentando actualizar placeholder (intento ${retries}/${maxRetries})`);
                setTimeout(tryUpdate, 200);
            } else {
                console.error('❌ No se pudo encontrar el campo de búsqueda después de varios intentos');
            }
        }
        
        tryUpdate();
    }
    
    // Función para restaurar el placeholder original
    function restoreSearchPlaceholder() {
        const searchInput = document.getElementById('address_search');
        if (searchInput && searchInput.dataset.originalPlaceholder) {
            searchInput.placeholder = searchInput.dataset.originalPlaceholder;
            searchInput.style.fontStyle = '';
            searchInput.style.color = '';
            
            console.log('🔍 Placeholder restaurado');
        }
    }
    
    // Función para geocodificación inversa
    function reverseGeocode(lat, lng) {
        console.log('🌍 Iniciando geocodificación inversa para:', lat, lng);
        
        const formData = new FormData();
        formData.append('action', 'nominatim_reverse_despachos');
        formData.append('nonce', pluginDespachosAjax.nonce);
        formData.append('lat', lat);
        formData.append('lng', lng);
        
        console.log('🌍 Enviando petición a:', pluginDespachosAjax.ajaxurl);
        
        fetch(pluginDespachosAjax.ajaxurl, {
            method: 'POST',
            body: formData
        })
        .then(response => {
            console.log('🌍 Respuesta recibida:', response.status, response.statusText);
            return response.json();
        })
        .then(data => {
            console.log('🌍 Datos de geocodificación:', data);
            
            if (data.success && data.data) {
                let address;
                console.log('🌍 Datos de dirección:', data.data);
                
                if (data.data.display_name) {
                    address = data.data.display_name;
                    console.log('🌍 Usando display_name:', address);
                } else if (data.data.address) {
                    const addr = data.data.address;
                    console.log('🌍 Usando address object:', addr);
                    const parts = [];
                    if (addr.road) parts.push(addr.road);
                    if (addr.house_number) parts.push(addr.house_number);
                    if (addr.suburb) parts.push(addr.suburb);
                    if (addr.city) parts.push(addr.city);
                    if (addr.state) parts.push(addr.state);
                    if (addr.country) parts.push(addr.country);
                    
                    address = parts.length > 0 ? parts.join(', ') : `Ubicación en ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
                    console.log('🌍 Dirección construida:', address);
                } else {
                    address = `Ubicación en ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
                    console.log('🌍 Usando coordenadas como fallback:', address);
                }
                
                console.log('🌍 Dirección final:', address);
                updateMarker(lat, lng, address);
                updateLocationInfo(lat, lng, address);
                updateFormFields(lat, lng, address);
                updateSearchPlaceholderWithRetry(address);
            } else {
                console.warn('🌍 Geocodificación falló, usando coordenadas');
                const address = `Ubicación en ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
                updateMarker(lat, lng, address);
                updateLocationInfo(lat, lng, address);
                updateFormFields(lat, lng, address);
                updateSearchPlaceholderWithRetry(address);
            }
        })
        .catch(error => {
            console.error('🌍 Error en geocodificación inversa:', error);
            
            // Intentar geocodificación directa con Nominatim como respaldo
            console.log('🌍 Intentando geocodificación directa como respaldo...');
            directGeocodeFallback(lat, lng);
        });
    }
    
    // Función de respaldo para geocodificación directa
    function directGeocodeFallback(lat, lng) {
        console.log('🌍 Ejecutando geocodificación directa de respaldo...');
        
        const url = `https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&zoom=18&addressdetails=1&accept-language=es`;
        
        fetch(url, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'Accept-Language': 'es,es-ES;q=0.9,en;q=0.8',
                'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
            }
        })
        .then(response => {
            console.log('🌍 Respuesta de respaldo:', response.status);
            return response.json();
        })
        .then(data => {
            console.log('🌍 Datos de respaldo:', data);
            
            let address;
            if (data && data.display_name) {
                address = data.display_name;
                console.log('🌍 Dirección obtenida por respaldo:', address);
            } else {
                address = `Ubicación en ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
                console.log('🌍 Usando coordenadas como último recurso');
            }
            
            updateMarker(lat, lng, address);
            updateLocationInfo(lat, lng, address);
            updateFormFields(lat, lng, address);
            updateSearchPlaceholderWithRetry(address);
        })
        .catch(error => {
            console.error('🌍 Error en geocodificación de respaldo:', error);
            const address = `Ubicación en ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
            updateMarker(lat, lng, address);
            updateLocationInfo(lat, lng, address);
            updateFormFields(lat, lng, address);
            updateSearchPlaceholderWithRetry(address);
        });
    }
    
    // Función para actualizar información de ubicación (OCULTA)
    function updateLocationInfo(lat, lng, address) {
        const latDisplay = document.getElementById('latitude-display');
        const lngDisplay = document.getElementById('longitude-display');
        const addressDisplay = document.getElementById('full-address-display');
        
        if (latDisplay) latDisplay.textContent = lat.toFixed(6);
        if (lngDisplay) lngDisplay.textContent = lng.toFixed(6);
        if (addressDisplay) addressDisplay.textContent = address;
        
        console.log('📍 Ubicación actualizada (oculta):', {
            lat: lat.toFixed(6),
            lng: lng.toFixed(6),
            address: address
        });
    }
    
    // Función para actualizar campos del formulario
    function updateFormFields(lat, lng, address) {
        const latField = document.getElementById('delivery_latitude');
        const lngField = document.getElementById('delivery_longitude');
        const addressField = document.getElementById('delivery_full_address');
        
        if (latField) latField.value = lat;
        if (lngField) lngField.value = lng;
        if (addressField) addressField.value = address;
        
        // Actualizar el campo billing_address_1 de WooCommerce
        const billingAddressField = document.getElementById('billing_address_1');
        if (billingAddressField) {
            billingAddressField.value = address;
            console.log('Campo billing_address_1 actualizado con:', address);
        }
    }
    
    // Función para actualizar placeholder del campo de búsqueda
    function updateSearchPlaceholder(address) {
        const searchInput = document.getElementById('address_search');
        if (searchInput && address) {
            if (!searchInput.dataset.originalPlaceholder) {
                searchInput.dataset.originalPlaceholder = searchInput.placeholder;
            }
            searchInput.placeholder = address;
            if (!searchInput.value.trim()) {
                searchInput.value = '';
            }
            console.log('🔍 Placeholder actualizado:', address);
        }
    }
    
    // Función para restaurar placeholder original
    function restoreSearchPlaceholder() {
        const searchInput = document.getElementById('address_search');
        if (searchInput && searchInput.dataset.originalPlaceholder) {
            searchInput.placeholder = searchInput.dataset.originalPlaceholder;
            console.log('🔍 Placeholder restaurado');
        }
    }
    
    // === FUNCIONALIDAD DE BÚSQUEDA CON SUGERENCIAS ===
    
    // Función para mostrar sugerencias
    function showSuggestions(suggestions) {
        console.log('🔍 Mostrando sugerencias:', suggestions);
        
        const suggestionsContainer = document.getElementById('search-suggestions');
        if (!suggestionsContainer) {
            console.error('❌ Contenedor de sugerencias no encontrado');
            return;
        }

        if (suggestions.length === 0) {
            suggestionsContainer.innerHTML = '<div class="no-suggestions">No se encontraron sugerencias</div>';
            suggestionsContainer.style.display = 'block';
            return;
        }

        const suggestionsHTML = suggestions.map((suggestion, index) => {
            const icon = 'fas fa-map-marker-alt';
            const highlightedText = highlightSearchTerm(suggestion.display_name, document.getElementById('address_search').value);
            
            return `
                <div class="suggestion-item" data-index="${index}" data-lat="${suggestion.lat}" data-lng="${suggestion.lon}" data-address="${suggestion.display_name}">
                    <i class="suggestion-icon ${icon}"></i>
                    <div class="suggestion-text">
                        <div>${highlightedText}</div>
                        ${suggestion.address ? `<div class="suggestion-address">${suggestion.address}</div>` : ''}
                    </div>
                </div>
            `;
        }).join('');

        suggestionsContainer.innerHTML = suggestionsHTML;
        suggestionsContainer.style.display = 'block';
        currentSuggestions = suggestions;
        selectedSuggestionIndex = -1;
        
        // Agregar event listeners a las sugerencias
        suggestionsContainer.querySelectorAll('.suggestion-item').forEach((item, index) => {
            item.addEventListener('click', function() {
                selectSuggestion(index);
            });
            
            item.addEventListener('mouseenter', function() {
                clearSelection();
                this.classList.add('active');
                selectedSuggestionIndex = index;
            });
        });
    }
    
    // Función para resaltar término de búsqueda
    function highlightSearchTerm(text, searchTerm) {
        if (!searchTerm) return text;
        const regex = new RegExp(`(${searchTerm.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
        return text.replace(regex, '<span class="suggestion-highlight">$1</span>');
    }
    
    // Función para seleccionar sugerencia
    function selectSuggestion(index) {
        if (index >= 0 && index < currentSuggestions.length) {
            const suggestion = currentSuggestions[index];
            const searchInput = document.getElementById('address_search');
            
            searchInput.value = suggestion.display_name;
            hideSuggestions();
            
            const lat = parseFloat(suggestion.lat);
            const lng = parseFloat(suggestion.lon);
            
            updateMarker(lat, lng, suggestion.display_name);
            updateLocationInfo(lat, lng, suggestion.display_name);
            updateFormFields(lat, lng, suggestion.display_name);
            updateSearchPlaceholder(suggestion.display_name);
            map.setView([lat, lng], 16);
            
            console.log('Sugerencia seleccionada:', suggestion.display_name);
        }
    }
    
    // Función para ocultar sugerencias
    function hideSuggestions() {
        const suggestionsContainer = document.getElementById('search-suggestions');
        if (suggestionsContainer) {
            suggestionsContainer.style.display = 'none';
            currentSuggestions = [];
            selectedSuggestionIndex = -1;
        }
    }
    
    // Función para limpiar selección visual
    function clearSelection() {
        document.querySelectorAll('.suggestion-item').forEach(item => {
            item.classList.remove('active');
        });
    }
    
    // Función para buscar sugerencias
    function searchSuggestions(searchTerm) {
        console.log('🔍 Buscando sugerencias para:', searchTerm);
        
        if (searchTerm.length < 3) {
            hideSuggestions();
            return;
        }

        const formData = new FormData();
        formData.append('action', 'nominatim_search_despachos');
        formData.append('nonce', pluginDespachosAjax.nonce);
        formData.append('search_term', searchTerm);
        formData.append('limit', 5);
        
        fetch(pluginDespachosAjax.ajaxurl, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success && data.data && data.data.length > 0) {
                const suggestions = data.data.map(result => ({
                    lat: result.lat,
                    lon: result.lon,
                    display_name: result.display_name,
                    address: result.address ? formatAddress(result.address) : null,
                    type: 'location'
                }));
                
                showSuggestions(suggestions);
            } else {
                showSuggestions([]);
            }
        })
        .catch(error => {
            console.error('❌ Error buscando sugerencias:', error);
            hideSuggestions();
        });
    }
    
    // Función para formatear dirección
    function formatAddress(address) {
        const parts = [];
        if (address.road) parts.push(address.road);
        if (address.house_number) parts.push(address.house_number);
        if (address.suburb) parts.push(address.suburb);
        if (address.city) parts.push(address.city);
        if (address.state) parts.push(address.state);
        return parts.join(', ');
    }
    
    // === EVENT LISTENERS ===
    
    // Event Listeners para Ubigeo
    $(document).on('change', '#rt_ubigeo_departamento', function() {
        console.log('Evento: Cambio en rt_ubigeo_departamento');
        $('#billing_empresa_envio').val('').prop('selectedIndex', 0);
        $('#billing_agencia_envio').val('').prop('selectedIndex', 0);
        
        // Obtener texto del departamento considerando Select2
        let deptText = $(this).find('option:selected').text().toLowerCase().trim();
        if ($(this).hasClass('select2-hidden-accessible')) {
            const selectedOption = $(this).find('option:selected');
            if (selectedOption.length) {
                deptText = selectedOption.text().toLowerCase().trim();
            }
        }
        
        console.log('Departamento seleccionado (texto):', deptText);
        
        if (deptText === 'callao') {
            console.log('Callao seleccionado - Ocultando campos de envío');
            $('#shipping-info-wrapper').hide();
            $('#delivery-map-wrapper').hide();
        } else if (deptText === 'lima') {
            console.log('Lima seleccionado - Evaluando con provincia');
            toggleFieldsByLocation();
        } else {
            console.log('Departamento ≠ Lima/Callao - Mostrando campos de envío');
            $('#shipping-info-wrapper').show();
            $('#delivery-map-wrapper').show();
            initializeMapIfNeeded();
        }
    });
    
    $(document).on('change', '#rt_ubigeo_provincia', function() {
        console.log('Evento: Cambio en rt_ubigeo_provincia');
        $('#billing_empresa_envio').val('').prop('selectedIndex', 0);
        $('#billing_agencia_envio').val('').prop('selectedIndex', 0);
        toggleFieldsByLocation();
    });
    
    // Listener para Select2 si está disponible
    $(document).on('select2:select', '#rt_ubigeo_departamento', function(e) {
        console.log('Evento Select2: Cambio en rt_ubigeo_departamento');
        $('#billing_empresa_envio').val('').prop('selectedIndex', 0);
        $('#billing_agencia_envio').val('').prop('selectedIndex', 0);
        setTimeout(toggleFieldsByLocation, 100);
    });
    
    $(document).on('select2:select', '#rt_ubigeo_provincia', function(e) {
        console.log('Evento Select2: Cambio en rt_ubigeo_provincia');
        $('#billing_empresa_envio').val('').prop('selectedIndex', 0);
        $('#billing_agencia_envio').val('').prop('selectedIndex', 0);
        setTimeout(toggleFieldsByLocation, 100);
    });
    
    // Listener adicional para detectar cuando Select2 se inicializa
    $(document).on('select2:ready', function() {
        console.log('Select2 listo, re-inicializando campos...');
        setTimeout(initializeFields, 200);
    });
    
    // Event Listeners para empresa de envío
    $(document).on('change', '#billing_empresa_envio', function() {
        const empresaId = $(this).val();
        console.log('Evento: Cambio en billing_empresa_envio - Empresa ID:', empresaId);
        
        $('#billing_agencia_envio').val('');
        
        // Verificar si el campo de agencia es un select o input
        if ($('#billing_agencia_envio').is('select')) {
            console.log('Campo agencia es SELECT - Modo lista');
            if (empresaId && empresaId !== '') {
                loadAgencies(empresaId);
            }
        } else {
            console.log('Campo agencia es INPUT - Modo texto');
        }
    });
    
    // Event Listeners para el mapa
    $(document).on('click', '#use-current-location', function(e) {
        e.preventDefault();
        
        const button = $(this);
        const originalContent = button.html();
        
        // Agregar animación de carga
        button.html('<i class="fas fa-spinner fa-spin"></i> <span>Obteniendo ubicación...</span>');
        button.prop('disabled', true);
        button.addClass('loading');
        
        if (navigator.geolocation) {
            const options = {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 60000
            };
            
            navigator.geolocation.getCurrentPosition(
                function(position) {
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;
                    const accuracy = position.coords.accuracy;
                    currentLocation = { lat, lng, accuracy };
                    
                    console.log('Ubicación obtenida con precisión de:', accuracy, 'metros');
                    
                    // Actualizar botón con éxito
                    button.html('<i class="fas fa-check-circle"></i> <span>Ubicación encontrada</span>');
                    button.removeClass('loading').addClass('success');
                    
                    // Procesar ubicación
                    reverseGeocode(lat, lng);
                    
                    // Restaurar botón después de 2 segundos
                    setTimeout(() => {
                        button.html(originalContent);
                        button.prop('disabled', false);
                        button.removeClass('success loading');
                    }, 2000);
                },
                function(error) {
                    console.error('Error obteniendo ubicación:', error);
                    
                    // Actualizar botón con error
                    button.html('<i class="fas fa-exclamation-triangle"></i> <span>Error</span>');
                    button.removeClass('loading').addClass('error');
                    
                    let errorMessage = 'No se pudo obtener tu ubicación actual. ';
                    
                    switch(error.code) {
                        case error.PERMISSION_DENIED:
                            errorMessage += 'Permiso denegado. Por favor, permite el acceso a la ubicación.';
                            break;
                        case error.POSITION_UNAVAILABLE:
                            errorMessage += 'Información de ubicación no disponible.';
                            break;
                        case error.TIMEOUT:
                            errorMessage += 'Tiempo de espera agotado.';
                            break;
                        default:
                            errorMessage += 'Error desconocido.';
                    }
                    
                    // Restaurar botón después de 3 segundos
                    setTimeout(() => {
                        button.html(originalContent);
                        button.prop('disabled', false);
                        button.removeClass('error loading');
                    }, 3000);
                    
                    alert(errorMessage + ' Por favor, selecciona una ubicación en el mapa.');
                },
                options
            );
        } else {
            // Actualizar botón con error
            button.html('<i class="fas fa-exclamation-triangle"></i> <span>No soportado</span>');
            button.removeClass('loading').addClass('error');
            
            // Restaurar botón después de 2 segundos
            setTimeout(() => {
                button.html(originalContent);
                button.prop('disabled', false);
                button.removeClass('error loading');
            }, 2000);
            
            alert('Tu navegador no soporta geolocalización. Por favor, selecciona una ubicación en el mapa.');
        }
    });
    
    $(document).on('click', '#search_button', function() {
        const searchTerm = $('#address_search').val().trim();
        if (searchTerm) {
            const searchButton = $(this);
            const originalContent = searchButton.html();
            searchButton.html('<i class="fas fa-spinner fa-spin"></i> <span>Buscando...</span>');
            searchButton.prop('disabled', true);
            
            searchAddress(searchTerm).finally(() => {
                searchButton.html(originalContent);
                searchButton.prop('disabled', false);
            });
        } else {
            alert('Por favor, ingresa una dirección para buscar');
        }
    });
    
    // Función para buscar dirección
    function searchAddress(searchTerm) {
        const formData = new FormData();
        formData.append('action', 'nominatim_search_despachos');
        formData.append('nonce', pluginDespachosAjax.nonce);
        formData.append('search_term', searchTerm);
        
        return fetch(pluginDespachosAjax.ajaxurl, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success && data.data && data.data.length > 0) {
                const result = data.data[0];
                const lat = parseFloat(result.lat);
                const lng = parseFloat(result.lon);
                
                let address;
                if (result.display_name) {
                    address = result.display_name;
                } else if (result.address) {
                    const addr = result.address;
                    const parts = [];
                    if (addr.road) parts.push(addr.road);
                    if (addr.house_number) parts.push(addr.house_number);
                    if (addr.suburb) parts.push(addr.suburb);
                    if (addr.city) parts.push(addr.city);
                    if (addr.state) parts.push(addr.state);
                    if (addr.country) parts.push(addr.country);
                    
                    address = parts.length > 0 ? parts.join(', ') : `${searchTerm}, ubicación en ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
                } else {
                    address = `${searchTerm}, ubicación en ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
                }
                
                updateMarker(lat, lng, address);
                updateLocationInfo(lat, lng, address);
                updateFormFields(lat, lng, address);
                map.setView([lat, lng], 16);
                
                console.log('Dirección encontrada:', address);
            } else {
                alert('No se encontró la dirección: ' + searchTerm);
            }
        })
        .catch(error => {
            console.error('Error en búsqueda de dirección:', error);
            alert('Error al buscar la dirección. Por favor, intenta de nuevo.');
        });
    }
    
    // Event Listeners para búsqueda con sugerencias
    $(document).on('input', '#address_search', function() {
        clearTimeout(searchTimeout);
        const searchTerm = $(this).val().trim();
        
        if (searchTerm.length > 0) {
            restoreSearchPlaceholder();
        }
        
        if (searchTerm.length >= 3) {
            searchTimeout = setTimeout(() => {
                searchSuggestions(searchTerm);
            }, 300);
        } else {
            hideSuggestions();
        }
    });
    
    $(document).on('focus', '#address_search', function() {
        if ($(this).val().trim().length >= 3 && currentSuggestions.length > 0) {
            $('#search-suggestions').show();
        }
    });
    
    // Clic fuera para ocultar sugerencias
    $(document).on('click', function(e) {
        if (!$(e.target).closest('.search-input-container').length) {
            hideSuggestions();
        }
    });
    
    // Navegación con teclado
    $(document).on('keydown', '#address_search', function(e) {
        const suggestionsContainer = $('#search-suggestions');
        if (suggestionsContainer.css('display') === 'none') return;

        switch(e.key) {
            case 'ArrowDown':
                e.preventDefault();
                if (selectedSuggestionIndex < currentSuggestions.length - 1) {
                    clearSelection();
                    selectedSuggestionIndex++;
                    suggestionsContainer.children().eq(selectedSuggestionIndex).addClass('active');
                }
                break;
            case 'ArrowUp':
                e.preventDefault();
                if (selectedSuggestionIndex > 0) {
                    clearSelection();
                    selectedSuggestionIndex--;
                    suggestionsContainer.children().eq(selectedSuggestionIndex).addClass('active');
                }
                break;
            case 'Enter':
                e.preventDefault();
                if (selectedSuggestionIndex >= 0) {
                    selectSuggestion(selectedSuggestionIndex);
                } else {
                    $('#search_button').click();
                }
                break;
            case 'Escape':
                hideSuggestions();
                break;
        }
    });
    
    // Restaurar placeholder cuando el usuario empiece a escribir
    $(document).on('input focus', '#address_search', function() {
        restoreSearchPlaceholder();
    });
    
    $(document).on('click', '#confirm-location', function() {
        const lat = $('#delivery_latitude').val();
        const lng = $('#delivery_longitude').val();
        const address = $('#delivery_full_address').val();
        
        console.log('Confirmando ubicación - Lat:', lat, 'Lng:', lng, 'Address:', address);
        
        if (lat && lng && address) {
            const billingAddressField = $('#billing_address_1');
            if (billingAddressField.length) {
                billingAddressField.val(address);
                billingAddressField.css({
                    'background-color': '#f0f0f0',
                    'border-color': '#007cba'
                });
                
                setTimeout(() => {
                    billingAddressField.css({
                        'background-color': '',
                        'border-color': ''
                    });
                }, 2000);
            }
            
            alert('Ubicación confirmada y guardada en la dirección de facturación');
        } else {
            alert('Por favor, selecciona una ubicación en el mapa primero');
        }
    });
    
    // === INICIALIZACIÓN ===
    
    // Verificar que los campos existen
    console.log('Verificando existencia de campos:');
    console.log('- rt_ubigeo_departamento:', $('#rt_ubigeo_departamento').length);
    console.log('- rt_ubigeo_provincia:', $('#rt_ubigeo_provincia').length);
    console.log('- billing_empresa_envio:', $('#billing_empresa_envio').length);
    console.log('- billing_agencia_envio:', $('#billing_agencia_envio').length);
    console.log('- shipping-info-wrapper:', $('#shipping-info-wrapper').length);
    console.log('- delivery-map-wrapper:', $('#delivery-map-wrapper').length);
    
    // Verificar estado inicial del contenedor
    console.log('Estado inicial del contenedor:');
    console.log('- shipping-info-wrapper visible:', $('#shipping-info-wrapper').is(':visible'));
    console.log('- shipping-info-wrapper display:', $('#shipping-info-wrapper').css('display'));

    // Función para inicializar después de que Select2 esté listo
    function initializeAfterSelect2() {
        // Esperar a que Select2 esté inicializado
        if ($('#rt_ubigeo_departamento').hasClass('select2-hidden-accessible')) {
            console.log('Esperando a que Select2 esté listo...');
            setTimeout(() => {
                console.log('Select2 detectado, inicializando campos...');
                initializeFields();
            }, 500);
        } else {
            console.log('Select2 no detectado, inicializando inmediatamente...');
            initializeFields();
        }
    }
    
    // Función para verificar periódicamente si hay valores en Ubigeo
    function checkUbigeoValues() {
        const departamento = $('#rt_ubigeo_departamento').val();
        if (departamento && departamento !== '') {
            console.log('Valor de departamento detectado:', departamento);
            initializeFields();
            return true;
        }
        return false;
    }
    
    // Inicialización
    initializeAfterSelect2();
    
    // Verificar cada 500ms si hay valores en Ubigeo
    let ubigeoCheckInterval = setInterval(() => {
        if (checkUbigeoValues()) {
            clearInterval(ubigeoCheckInterval);
        }
    }, 500);
    
    // Limpiar el intervalo después de 10 segundos
    setTimeout(() => {
        clearInterval(ubigeoCheckInterval);
    }, 10000);
    
    // Re-inicializar cuando se actualice el checkout
    $(document.body).on('updated_checkout', function() {
        console.log('Evento: updated_checkout - Re-inicializando campos');
        setTimeout(initializeAfterSelect2, 200);
    });
    
    console.log('=== PLUGIN DESPACHOS - JAVASCRIPT CONFIGURADO ===');
});
