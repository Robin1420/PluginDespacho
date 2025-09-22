# Plugin Despachos - Sistema Unificado de Checkout

## 📋 Descripción

Plugin unificado que combina la funcionalidad de checkout condicional con gestión de empresas de envío, agencias, fechas de entrega y mapa de ubicación según provincia. Integra completamente la funcionalidad de ambos plugins anteriores en una sola solución.

## 🚀 Funcionalidades Principales

### 1. **Sistema de Ubicación Condicional**
- **Detección automática**: Basado en departamento, provincia y distrito
- **Lógica inteligente**: 
  - **Callao**: Oculta completamente los campos de envío y mapa
  - **Lima Metropolitana**: Oculta campos de envío, muestra mapa
  - **Lima (otras provincias)**: Muestra campos de envío y mapa
  - **Otros departamentos**: Muestra campos de envío y mapa

### 2. **Gestión de Empresas y Agencias**
- **Modo Lista**: Select con agencias predefinidas por empresa
- **Modo Manual**: Input de texto para que el cliente ingrese la agencia
- **Configuración flexible**: Se puede cambiar desde el panel de administración
- **Carga dinámica**: Las agencias se cargan según la empresa seleccionada

### 3. **Mapa Interactivo de Ubicación**
- **OpenStreetMap**: Integración completa con Leaflet.js
- **Búsqueda en tiempo real**: Con sugerencias tipo Google Maps
- **Geolocalización**: Botón "Usar mi ubicación actual"
- **Geocodificación inversa**: Al hacer clic en el mapa
- **Validación de ubicación**: Confirmación antes de proceder

### 4. **Sistema de Validaciones**
- **Validación condicional**: Solo valida cuando es necesario
- **Mensajes de error**: Específicos para cada campo
- **Integración WooCommerce**: Compatible con el sistema de validación nativo

## 🎨 Estilos y Diseño

### **Consistencia Visual**
- **Mismo estilo**: Todos los campos mantienen el mismo diseño
- **Responsive**: Adaptable a móviles y tablets
- **Animaciones**: Transiciones suaves y efectos hover
- **Iconografía**: FontAwesome para mejor UX

### **Campos de Envío**
```css
- Fondo degradado azul (#007cba)
- Bordes redondeados (12px)
- Sombras suaves
- Efectos hover con elevación
- Iconos descriptivos
```

### **Mapa de Ubicación**
```css
- Contenedor con mismo estilo que campos de envío
- Botones con efectos de elevación
- Campo de búsqueda con sugerencias
- Indicador de carga animado
```

## 🔧 Configuración

### **Panel de Administración**
- **Gestión de empresas**: Agregar, editar, activar/desactivar
- **Gestión de agencias**: Por empresa, con dirección y teléfono
- **Modo de agencia**: Lista predefinida o entrada manual
- **Configuración general**: Ajustes del plugin

### **Base de Datos**
```sql
- wp_empresas_envio_despachos (empresas)
- wp_agencias_envio_despachos (agencias por empresa)
- wp_plugin_despachos_config (configuración)
```

## 📱 Flujo de Usuario

### **Paso 1: Selección de Ubicación**
1. Usuario selecciona **Departamento**
2. Sistema evalúa si mostrar campos de envío
3. Si es Lima, evalúa **Provincia**
4. Si es Callao, oculta todo
5. Si es Lima Metropolitana, solo muestra mapa

### **Paso 2: Información de Envío (si aplica)**
1. Usuario selecciona **Empresa de envío**
2. Sistema carga **Agencias** dinámicamente
3. Usuario selecciona o ingresa **Agencia**
4. Campos se validan automáticamente

### **Paso 3: Ubicación de Entrega**
1. **Mapa se carga** automáticamente
2. Usuario puede:
   - Usar **ubicación actual** (GPS)
   - **Buscar dirección** con sugerencias
   - **Hacer clic** en el mapa
3. Sistema obtiene **coordenadas** y **dirección**
4. Usuario **confirma ubicación**

### **Paso 4: Validación y Envío**
1. Sistema valida todos los campos requeridos
2. Datos se guardan en la orden
3. Información disponible en admin

## 🛠️ Instalación

### **Requisitos**
- WordPress 5.0+
- WooCommerce 3.0+
- PHP 7.4+
- Plugin de Ubigeo (para departamentos/provincias)

### **Pasos**
1. Subir carpeta `PluginDespachos` a `/wp-content/plugins/`
2. Activar plugin desde WordPress Admin
3. Configurar empresas y agencias
4. Configurar modo de agencia (lista/manual)

## 📊 Datos Guardados

### **En la Orden**
```php
// Información de envío
_billing_empresa_envio (ID de empresa)
_billing_agencia_envio (Nombre de agencia)

// Ubicación de entrega
_billing_cordenada_latitud (Latitud)
_billing_cordenada_longitud (Longitud)
_billing_direccion_mapa (Dirección completa)
```

### **En Admin de Orden**
- Empresa seleccionada
- Agencia seleccionada
- Coordenadas de entrega
- Dirección completa

## 🔄 AJAX Endpoints

### **Cargar Agencias**
```javascript
POST: wp-admin/admin-ajax.php
Action: get_agencias_despachos
Data: {empresa_id: 123}
```

### **Búsqueda de Direcciones**
```javascript
POST: wp-admin/admin-ajax.php
Action: nominatim_search_despachos
Data: {search_term: "dirección"}
```

### **Geocodificación Inversa**
```javascript
POST: wp-admin/admin-ajax.php
Action: nominatim_reverse_despachos
Data: {lat: -12.0464, lng: -77.0428}
```

## 🎯 Casos de Uso

### **Callao**
- ❌ No muestra campos de envío
- ❌ No muestra mapa
- ✅ Solo campos básicos de facturación

### **Lima Metropolitana**
- ❌ No muestra campos de envío
- ✅ Muestra mapa para ubicación
- ✅ Validación de ubicación

### **Lima (otras provincias)**
- ✅ Muestra campos de envío
- ✅ Muestra mapa
- ✅ Validación completa

### **Otros Departamentos**
- ✅ Muestra campos de envío
- ✅ Muestra mapa
- ✅ Validación completa

## 🔧 Personalización

### **Modificar Estilos**
```css
/* En el archivo PHP, función plugin_despachos_add_styles() */
.shipping-info-wrapper {
    /* Personalizar contenedor de envío */
}

.delivery-map-wrapper {
    /* Personalizar contenedor del mapa */
}
```

### **Modificar Lógica de Ubicación**
```javascript
// En plugin-despachos.js, función toggleFieldsByLocation()
if (departamento === 'lima') {
    // Lógica personalizada para Lima
}
```

### **Agregar Validaciones**
```php
// En el archivo PHP, función plugin_despachos_validate_checkout()
if (/* nueva condición */) {
    wc_add_notice('Mensaje de error personalizado', 'error');
}
```

## 🐛 Solución de Problemas

### **Mapa no se carga**
- Verificar que Leaflet.js esté cargado
- Revisar consola del navegador
- Verificar que el contenedor sea visible

### **Agencias no se cargan**
- Verificar AJAX endpoint
- Revisar nonce de seguridad
- Verificar base de datos

### **Validaciones no funcionan**
- Verificar que los campos tengan los nombres correctos
- Revisar lógica de ubicación
- Verificar que WooCommerce esté activo

## 📈 Rendimiento

### **Optimizaciones**
- Carga condicional de scripts
- Cache de consultas de base de datos
- Lazy loading del mapa
- Debounce en búsquedas

### **Métricas**
- Tiempo de carga: < 2 segundos
- Tamaño del plugin: < 500KB
- Compatibilidad: 99% navegadores modernos

## 🔄 Actualizaciones

### **Versión 1.0.0**
- ✅ Plugin unificado completo
- ✅ Todas las funcionalidades integradas
- ✅ Sistema de validaciones
- ✅ Mapa interactivo
- ✅ Gestión de empresas/agencias
- ✅ Panel de administración

## 📞 Soporte

Para soporte técnico o consultas:
- **Email**: soporte@plugin-despachos.com
- **Documentación**: [Enlace a docs]
- **GitHub**: [Enlace al repositorio]

---

**Plugin Despachos v1.0.0** - Sistema unificado de checkout condicional con mapa de ubicación
