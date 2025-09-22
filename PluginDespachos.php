<?php
/**
 * Plugin Name: PluginDespachos
 * Description: Sistema completo de checkout condicional con gestión de empresas de envío, agencias, fechas de entrega y mapa de ubicación según provincia.
 * Author: Robinzon Sanchez
 * Version: 1.2.0
 * Text Domain: plugin-despachos
 */

if (!defined('ABSPATH')) exit;

// Verificar que WooCommerce esté activo
if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    return;
}

// === LIMPIEZA DE CACHE PARA ACTUALIZACIÓN FORZADA ===
add_action('init', 'plugin_despachos_force_update', 1);
function plugin_despachos_force_update() {
    // Limpiar cache de WordPress
    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
    }
    
    // Limpiar cache de transients
    if (function_exists('delete_transient')) {
        delete_transient('plugin_despachos_cache');
        delete_transient('empresas_envio_cache');
        delete_transient('agencias_envio_cache');
    }
    
    // Limpiar cache de opciones
    if (function_exists('wp_cache_delete')) {
        wp_cache_delete('plugin_despachos_config', 'options');
    }
    
    // Forzar recarga de scripts y estilos
    if (function_exists('wp_enqueue_scripts')) {
        wp_dequeue_script('plugin-despachos');
        wp_dequeue_style('plugin-despachos');
    }
}

// === ACTIVACIÓN DEL PLUGIN ===
register_activation_hook(__FILE__, 'plugin_despachos_activate');
register_deactivation_hook(__FILE__, 'plugin_despachos_deactivate');

function plugin_despachos_activate() {
    global $wpdb;
    
    // Limpiar cache al activar
    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
    }
    
    // Limpiar transients
    if (function_exists('delete_transient')) {
        delete_transient('plugin_despachos_cache');
        delete_transient('empresas_envio_cache');
        delete_transient('agencias_envio_cache');
    }
    
    $charset_collate = $wpdb->get_charset_collate();
    
    // Tabla de empresas de envío
    $table_empresas = $wpdb->prefix . 'empresas_envio_despachos';
    $sql_empresas = "CREATE TABLE $table_empresas (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        nombre varchar(255) NOT NULL,
        estado tinyint(1) DEFAULT 1,
        fecha_creacion datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate;";
    
    // Tabla de agencias
    $table_agencias = $wpdb->prefix . 'agencias_envio_despachos';
    $sql_agencias = "CREATE TABLE $table_agencias (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        empresa_id mediumint(9) NOT NULL,
        nombre varchar(255) NOT NULL,
        direccion text,
        telefono varchar(50),
        estado tinyint(1) DEFAULT 1,
        fecha_creacion datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY empresa_id (empresa_id)
    ) $charset_collate;";
    
    // Tabla de configuración del plugin
    $table_config = $wpdb->prefix . 'plugin_despachos_config';
    $sql_config = "CREATE TABLE $table_config (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        config_key varchar(100) NOT NULL,
        config_value text,
        fecha_creacion datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY config_key (config_key)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql_empresas);
    dbDelta($sql_agencias);
    dbDelta($sql_config);
    
    // Insertar configuración por defecto
    $wpdb->insert(
        $table_config,
        array(
            'config_key' => 'modo_agencia',
            'config_value' => 'lista'
        ),
        array('%s', '%s')
    );
    
    // Insertar empresas de ejemplo
    $empresas_ejemplo = array('Olva Courier', 'Serpost', 'Cargo Express', 'Transportes Flores');
    foreach ($empresas_ejemplo as $empresa) {
        $wpdb->insert(
            $table_empresas,
            array('nombre' => $empresa),
            array('%s')
        );
    }
    
    // Flush rewrite rules
    flush_rewrite_rules();
}

function plugin_despachos_deactivate() {
    // Limpiar cache al desactivar
    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
    }
    
    // Limpiar transients
    if (function_exists('delete_transient')) {
        delete_transient('plugin_despachos_cache');
        delete_transient('empresas_envio_cache');
        delete_transient('agencias_envio_cache');
    }
    
    // Flush rewrite rules
    flush_rewrite_rules();
}

// === MENÚ DE ADMINISTRACIÓN ===
add_action('admin_menu', 'plugin_despachos_admin_menu');
function plugin_despachos_admin_menu() {
    add_menu_page(
        'Plugin Despachos',
        'Despachos',
        'manage_options',
        'plugin-despachos',
        'plugin_despachos_admin_page',
        'dashicons-truck',
        30
    );
}

function plugin_despachos_admin_page() {
    global $wpdb;
    
    // Procesar formularios
    if ($_POST) {
        // Agregar empresa
        if (isset($_POST['action']) && $_POST['action'] === 'add_empresa' && wp_verify_nonce($_POST['nonce'], 'add_empresa')) {
            $result = $wpdb->insert(
                $wpdb->prefix . 'empresas_envio_despachos',
                array(
                    'nombre' => sanitize_text_field($_POST['nombre']),
                    'estado' => 1,
                    'fecha_creacion' => current_time('mysql')
                )
            );
            if ($result) {
                echo '<div class="notice notice-success"><p>Empresa agregada correctamente.</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Error al agregar la empresa.</p></div>';
            }
        }
        
        // Editar empresa
        if (isset($_POST['action']) && $_POST['action'] === 'edit_empresa' && wp_verify_nonce($_POST['nonce'], 'edit_empresa')) {
            $result = $wpdb->update(
                $wpdb->prefix . 'empresas_envio_despachos',
                array(
                    'nombre' => sanitize_text_field($_POST['nombre']),
                    'estado' => isset($_POST['estado']) ? 1 : 0
                ),
                array('id' => intval($_POST['empresa_id']))
            );
            if ($result !== false) {
                echo '<div class="notice notice-success"><p>Empresa actualizada correctamente.</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Error al actualizar la empresa.</p></div>';
            }
        }
        
        // Eliminar empresa
        if (isset($_POST['action']) && $_POST['action'] === 'delete_empresa' && wp_verify_nonce($_POST['nonce'], 'delete_empresa')) {
            $empresa_id = intval($_POST['empresa_id']);
            
            // Verificar si tiene agencias asociadas
            $agencias_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}agencias_envio_despachos WHERE empresa_id = %d",
                $empresa_id
            ));
            
            if ($agencias_count > 0) {
                echo '<div class="notice notice-error"><p>No se puede eliminar la empresa porque tiene agencias asociadas. Primero elimine las agencias.</p></div>';
            } else {
                $result = $wpdb->delete(
                    $wpdb->prefix . 'empresas_envio_despachos',
                    array('id' => $empresa_id)
                );
                if ($result) {
                    echo '<div class="notice notice-success"><p>Empresa eliminada correctamente.</p></div>';
                } else {
                    echo '<div class="notice notice-error"><p>Error al eliminar la empresa.</p></div>';
                }
            }
        }
        
        // Agregar agencia
        if (isset($_POST['action']) && $_POST['action'] === 'add_agencia' && wp_verify_nonce($_POST['nonce'], 'add_agencia')) {
            $result = $wpdb->insert(
                $wpdb->prefix . 'agencias_envio_despachos',
                array(
                    'empresa_id' => intval($_POST['empresa_id']),
                    'nombre' => sanitize_text_field($_POST['nombre']),
                    'direccion' => sanitize_text_field($_POST['direccion']),
                    'telefono' => sanitize_text_field($_POST['telefono']),
                    'estado' => 1,
                    'fecha_creacion' => current_time('mysql')
                )
            );
            if ($result) {
                echo '<div class="notice notice-success"><p>Agencia agregada correctamente.</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Error al agregar la agencia.</p></div>';
            }
        }
        
        // Editar agencia
        if (isset($_POST['action']) && $_POST['action'] === 'edit_agencia' && wp_verify_nonce($_POST['nonce'], 'edit_agencia')) {
            $result = $wpdb->update(
                $wpdb->prefix . 'agencias_envio_despachos',
                array(
                    'empresa_id' => intval($_POST['empresa_id']),
                    'nombre' => sanitize_text_field($_POST['nombre']),
                    'direccion' => sanitize_text_field($_POST['direccion']),
                    'telefono' => sanitize_text_field($_POST['telefono']),
                    'estado' => isset($_POST['estado']) ? 1 : 0
                ),
                array('id' => intval($_POST['agencia_id']))
            );
            if ($result !== false) {
                echo '<div class="notice notice-success"><p>Agencia actualizada correctamente.</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Error al actualizar la agencia.</p></div>';
            }
        }
        
        // Eliminar agencia
        if (isset($_POST['action']) && $_POST['action'] === 'delete_agencia' && wp_verify_nonce($_POST['nonce'], 'delete_agencia')) {
            $result = $wpdb->delete(
                $wpdb->prefix . 'agencias_envio_despachos',
                array('id' => intval($_POST['agencia_id']))
            );
            if ($result) {
                echo '<div class="notice notice-success"><p>Agencia eliminada correctamente.</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Error al eliminar la agencia.</p></div>';
            }
        }
        
        // Guardar configuración
        if (isset($_POST['action']) && $_POST['action'] === 'save_config' && wp_verify_nonce($_POST['nonce'], 'save_config')) {
            $modo_agencia = sanitize_text_field($_POST['modo_agencia']);
            $wpdb->replace(
                $wpdb->prefix . 'plugin_despachos_config',
                array(
                    'config_key' => 'modo_agencia',
                    'config_value' => $modo_agencia
                )
            );
            echo '<div class="notice notice-success"><p>Configuración guardada correctamente.</p></div>';
        }
    }
    
    // Obtener empresas
    $empresas = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}empresas_envio_despachos ORDER BY nombre");
    
    // Obtener agencias con nombre de empresa
    $agencias = $wpdb->get_results("
        SELECT a.*, e.nombre as empresa_nombre 
        FROM {$wpdb->prefix}agencias_envio_despachos a 
        LEFT JOIN {$wpdb->prefix}empresas_envio_despachos e ON a.empresa_id = e.id 
        ORDER BY e.nombre, a.nombre
    ");
    
    // Obtener configuración
    $modo_agencia = $wpdb->get_var("SELECT config_value FROM {$wpdb->prefix}plugin_despachos_config WHERE config_key = 'modo_agencia'");
    if (!$modo_agencia) {
        $modo_agencia = 'lista';
    }
    
    ?>
    <div class="wrap">
        <h1><i class="dashicons dashicons-admin-tools"></i> Plugin Despachos - Gestión de Envíos</h1>
        
        <!-- Pestañas -->
        <div class="nav-tab-wrapper">
            <a href="#empresas" class="nav-tab nav-tab-active" data-tab="empresas">Empresas de Envío</a>
            <a href="#agencias" class="nav-tab" data-tab="agencias">Agencias de Envío</a>
            <a href="#configuracion" class="nav-tab" data-tab="configuracion">Configuración</a>
        </div>
        
        <!-- Pestaña Empresas -->
        <div id="empresas-tab" class="tab-content active">
            <div class="card">
                <h2><i class="dashicons dashicons-building"></i> Gestión de Empresas de Envío</h2>
                
                <!-- Formulario para agregar/editar empresa -->
                <div class="form-container">
                    <h3 id="empresa-form-title">Agregar Nueva Empresa</h3>
                    <form method="post" id="empresa-form" class="form-inline">
                        <?php wp_nonce_field('add_empresa', 'nonce'); ?>
                        <input type="hidden" name="action" value="add_empresa" id="empresa-action">
                        <input type="hidden" name="empresa_id" id="empresa-id">
                        
                        <div class="form-group">
                            <label for="empresa-nombre">Nombre de la empresa:</label>
                            <input type="text" name="nombre" id="empresa-nombre" placeholder="Nombre de la empresa" required>
                        </div>
                        
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="estado" id="empresa-estado" checked> Activo
                            </label>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="button button-primary" id="empresa-submit">
                                <i class="dashicons dashicons-plus-alt"></i> Agregar Empresa
                            </button>
                            <button type="button" class="button" id="empresa-cancel" style="display: none;">
                                <i class="dashicons dashicons-no"></i> Cancelar
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- Tabla de empresas -->
                <div class="table-container">
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nombre</th>
                                <th>Estado</th>
                                <th>Fecha Creación</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($empresas as $empresa): ?>
                            <tr data-empresa-id="<?php echo $empresa->id; ?>">
                                <td><?php echo $empresa->id; ?></td>
                                <td class="empresa-nombre"><?php echo esc_html($empresa->nombre); ?></td>
                                <td>
                                    <span class="status-badge <?php echo $empresa->estado ? 'active' : 'inactive'; ?>">
                                        <?php echo $empresa->estado ? 'Activo' : 'Inactivo'; ?>
                                    </span>
                                </td>
                                <td><?php echo date('d/m/Y H:i', strtotime($empresa->fecha_creacion)); ?></td>
                                <td>
                                    <button class="button button-small edit-empresa" data-id="<?php echo $empresa->id; ?>" data-nombre="<?php echo esc_attr($empresa->nombre); ?>" data-estado="<?php echo $empresa->estado; ?>">
                                        <i class="dashicons dashicons-edit"></i> Editar
                                    </button>
                                    <button class="button button-small button-link-delete delete-empresa" data-id="<?php echo $empresa->id; ?>" data-nombre="<?php echo esc_attr($empresa->nombre); ?>">
                                        <i class="dashicons dashicons-trash"></i> Eliminar
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- Pestaña Agencias -->
        <div id="agencias-tab" class="tab-content">
            <div class="card">
                <h2><i class="dashicons dashicons-location"></i> Gestión de Agencias de Envío</h2>
                
                <!-- Formulario para agregar/editar agencia -->
                <div class="form-container">
                    <h3 id="agencia-form-title">Agregar Nueva Agencia</h3>
                    <form method="post" id="agencia-form" class="form-inline">
                        <?php wp_nonce_field('add_agencia', 'nonce'); ?>
                        <input type="hidden" name="action" value="add_agencia" id="agencia-action">
                        <input type="hidden" name="agencia_id" id="agencia-id">
                        
                        <div class="form-group">
                            <label for="agencia-empresa">Empresa:</label>
                            <select name="empresa_id" id="agencia-empresa" required>
                                <option value="">Seleccionar empresa</option>
                                <?php foreach ($empresas as $empresa): ?>
                                <option value="<?php echo $empresa->id; ?>"><?php echo esc_html($empresa->nombre); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="agencia-nombre">Nombre de la agencia:</label>
                            <input type="text" name="nombre" id="agencia-nombre" placeholder="Nombre de la agencia" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="agencia-direccion">Dirección:</label>
                            <input type="text" name="direccion" id="agencia-direccion" placeholder="Dirección">
                        </div>
                        
                        <div class="form-group">
                            <label for="agencia-telefono">Teléfono:</label>
                            <input type="text" name="telefono" id="agencia-telefono" placeholder="Teléfono">
                        </div>
                        
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="estado" id="agencia-estado" checked> Activo
                            </label>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="button button-primary" id="agencia-submit">
                                <i class="dashicons dashicons-plus-alt"></i> Agregar Agencia
                            </button>
                            <button type="button" class="button" id="agencia-cancel" style="display: none;">
                                <i class="dashicons dashicons-no"></i> Cancelar
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- Tabla de agencias -->
                <div class="table-container">
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Empresa</th>
                                <th>Nombre</th>
                                <th>Dirección</th>
                                <th>Teléfono</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($agencias as $agencia): ?>
                            <tr data-agencia-id="<?php echo $agencia->id; ?>">
                                <td><?php echo $agencia->id; ?></td>
                                <td><?php echo esc_html($agencia->empresa_nombre); ?></td>
                                <td class="agencia-nombre"><?php echo esc_html($agencia->nombre); ?></td>
                                <td><?php echo esc_html($agencia->direccion); ?></td>
                                <td><?php echo esc_html($agencia->telefono); ?></td>
                                <td>
                                    <span class="status-badge <?php echo $agencia->estado ? 'active' : 'inactive'; ?>">
                                        <?php echo $agencia->estado ? 'Activo' : 'Inactivo'; ?>
                                    </span>
                                </td>
                                <td>
                                    <button class="button button-small edit-agencia" 
                                            data-id="<?php echo $agencia->id; ?>" 
                                            data-empresa-id="<?php echo $agencia->empresa_id; ?>"
                                            data-nombre="<?php echo esc_attr($agencia->nombre); ?>" 
                                            data-direccion="<?php echo esc_attr($agencia->direccion); ?>" 
                                            data-telefono="<?php echo esc_attr($agencia->telefono); ?>" 
                                            data-estado="<?php echo $agencia->estado; ?>">
                                        <i class="dashicons dashicons-edit"></i> Editar
                                    </button>
                                    <button class="button button-small button-link-delete delete-agencia" 
                                            data-id="<?php echo $agencia->id; ?>" 
                                            data-nombre="<?php echo esc_attr($agencia->nombre); ?>">
                                        <i class="dashicons dashicons-trash"></i> Eliminar
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- Pestaña Configuración -->
        <div id="configuracion-tab" class="tab-content">
            <div class="card">
                <h2><i class="dashicons dashicons-admin-settings"></i> Configuración del Plugin</h2>
                
                <form method="post" class="config-form">
                    <?php wp_nonce_field('save_config', 'nonce'); ?>
                    <input type="hidden" name="action" value="save_config">
                    
                    <div class="config-section">
                        <h3>Modo de Selección de Agencia</h3>
                        <p>Configura cómo los usuarios seleccionarán la agencia de envío en el checkout.</p>
                        
                        <div class="radio-group">
                            <label class="radio-option">
                                <input type="radio" name="modo_agencia" value="lista" <?php checked($modo_agencia, 'lista'); ?>>
                                <div class="radio-content">
                                    <strong>Lista desplegable</strong>
                                    <p>Los usuarios seleccionan de una lista de agencias predefinidas</p>
                                </div>
                            </label>
                            
                            <label class="radio-option">
                                <input type="radio" name="modo_agencia" value="manual" <?php checked($modo_agencia, 'manual'); ?>>
                                <div class="radio-content">
                                    <strong>Campo de texto libre</strong>
                                    <p>Los usuarios pueden escribir el nombre de la agencia manualmente</p>
                                </div>
                            </label>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="button button-primary">
                            <i class="dashicons dashicons-saved"></i> Guardar Configuración
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal de confirmación -->
    <div id="confirm-modal" class="modal" style="display: none;">
        <div class="modal-content">
            <h3>Confirmar Eliminación</h3>
            <p id="confirm-message"></p>
            <div class="modal-actions">
                <button class="button button-primary" id="confirm-yes">Sí, Eliminar</button>
                <button class="button" id="confirm-no">Cancelar</button>
            </div>
        </div>
    </div>
    
    <style>
    /* Estilos mejorados para la interfaz de administración */
    .nav-tab-wrapper {
        margin-bottom: 20px;
    }
    
    .tab-content {
        display: none;
    }
    
    .tab-content.active {
        display: block;
    }
    
    .form-container {
        background: #f9f9f9;
        border: 1px solid #ddd;
        border-radius: 8px;
        padding: 20px;
        margin-bottom: 30px;
    }
    
    .form-inline {
        display: flex;
        flex-wrap: wrap;
        gap: 15px;
        align-items: end;
    }
    
    .form-group {
        display: flex;
        flex-direction: column;
        min-width: 200px;
    }
    
    .form-group label {
        font-weight: 600;
        margin-bottom: 5px;
        color: #333;
    }
    
    .form-group input,
    .form-group select {
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-radius: 4px;
        font-size: 14px;
    }
    
    .form-actions {
        display: flex;
        gap: 10px;
        align-items: center;
    }
    
    .table-container {
        overflow-x: auto;
    }
    
    .status-badge {
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 12px;
        font-weight: 600;
        text-transform: uppercase;
    }
    
    .status-badge.active {
        background: #d4edda;
        color: #155724;
    }
    
    .status-badge.inactive {
        background: #f8d7da;
        color: #721c24;
    }
    
    .button-small {
        padding: 4px 8px;
        font-size: 12px;
        height: auto;
        line-height: 1.4;
    }
    
    .button-small i {
        margin-right: 4px;
    }
    
    .config-section {
        margin-bottom: 30px;
        padding: 20px;
        background: #f9f9f9;
        border-radius: 8px;
    }
    
    .radio-group {
        display: flex;
        flex-direction: column;
        gap: 15px;
    }
    
    .radio-option {
        display: flex;
        align-items: flex-start;
        padding: 15px;
        border: 2px solid #ddd;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.3s ease;
    }
    
    .radio-option:hover {
        border-color: #007cba;
        background: #f0f8ff;
    }
    
    .radio-option input[type="radio"] {
        margin-right: 15px;
        margin-top: 2px;
    }
    
    .radio-content strong {
        display: block;
        margin-bottom: 5px;
        color: #333;
    }
    
    .radio-content p {
        margin: 0;
        color: #666;
        font-size: 14px;
    }
    
    .modal {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.5);
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .modal-content {
        background: white;
        padding: 30px;
        border-radius: 8px;
        max-width: 400px;
        width: 90%;
    }
    
    .modal-actions {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
        margin-top: 20px;
    }
    
    @media (max-width: 768px) {
        .form-inline {
            flex-direction: column;
        }
        
        .form-group {
            min-width: 100%;
        }
        
        .form-actions {
            justify-content: stretch;
        }
        
        .form-actions button {
            flex: 1;
        }
    }
    </style>
    
    <script>
    jQuery(document).ready(function($) {
        // Manejo de pestañas
        $('.nav-tab').on('click', function(e) {
            e.preventDefault();
            var tab = $(this).data('tab');
            
            $('.nav-tab').removeClass('nav-tab-active');
            $(this).addClass('nav-tab-active');
            
            $('.tab-content').removeClass('active');
            $('#' + tab + '-tab').addClass('active');
        });
        
        // Editar empresa
        $('.edit-empresa').on('click', function() {
            var id = $(this).data('id');
            var nombre = $(this).data('nombre');
            var estado = $(this).data('estado');
            
            $('#empresa-form-title').text('Editar Empresa');
            $('#empresa-action').val('edit_empresa');
            $('#empresa-id').val(id);
            $('#empresa-nombre').val(nombre);
            $('#empresa-estado').prop('checked', estado == 1);
            $('#empresa-submit').html('<i class="dashicons dashicons-saved"></i> Actualizar Empresa');
            $('#empresa-cancel').show();
            
            $('html, body').animate({
                scrollTop: $('#empresa-form').offset().top - 100
            }, 500);
        });
        
        // Cancelar edición de empresa
        $('#empresa-cancel').on('click', function() {
            resetEmpresaForm();
        });
        
        // Editar agencia
        $('.edit-agencia').on('click', function() {
            var id = $(this).data('id');
            var empresaId = $(this).data('empresa-id');
            var nombre = $(this).data('nombre');
            var direccion = $(this).data('direccion');
            var telefono = $(this).data('telefono');
            var estado = $(this).data('estado');
            
            $('#agencia-form-title').text('Editar Agencia');
            $('#agencia-action').val('edit_agencia');
            $('#agencia-id').val(id);
            $('#agencia-empresa').val(empresaId);
            $('#agencia-nombre').val(nombre);
            $('#agencia-direccion').val(direccion);
            $('#agencia-telefono').val(telefono);
            $('#agencia-estado').prop('checked', estado == 1);
            $('#agencia-submit').html('<i class="dashicons dashicons-saved"></i> Actualizar Agencia');
            $('#agencia-cancel').show();
            
            $('html, body').animate({
                scrollTop: $('#agencia-form').offset().top - 100
            }, 500);
        });
        
        // Cancelar edición de agencia
        $('#agencia-cancel').on('click', function() {
            resetAgenciaForm();
        });
        
        // Eliminar empresa
        $('.delete-empresa').on('click', function() {
            var id = $(this).data('id');
            var nombre = $(this).data('nombre');
            
            $('#confirm-message').text('¿Está seguro de que desea eliminar la empresa "' + nombre + '"? Esta acción no se puede deshacer.');
            $('#confirm-modal').show();
            
            $('#confirm-yes').off('click').on('click', function() {
                var form = $('<form method="post">');
                form.append('<input type="hidden" name="action" value="delete_empresa">');
                form.append('<input type="hidden" name="empresa_id" value="' + id + '">');
                form.append('<input type="hidden" name="nonce" value="<?php echo wp_create_nonce('delete_empresa'); ?>">');
                form.appendTo('body').submit();
            });
        });
        
        // Eliminar agencia
        $('.delete-agencia').on('click', function() {
            var id = $(this).data('id');
            var nombre = $(this).data('nombre');
            
            $('#confirm-message').text('¿Está seguro de que desea eliminar la agencia "' + nombre + '"? Esta acción no se puede deshacer.');
            $('#confirm-modal').show();
            
            $('#confirm-yes').off('click').on('click', function() {
                var form = $('<form method="post">');
                form.append('<input type="hidden" name="action" value="delete_agencia">');
                form.append('<input type="hidden" name="agencia_id" value="' + id + '">');
                form.append('<input type="hidden" name="nonce" value="<?php echo wp_create_nonce('delete_agencia'); ?>">');
                form.appendTo('body').submit();
            });
        });
        
        // Cerrar modal
        $('#confirm-no, #confirm-modal').on('click', function(e) {
            if (e.target === this) {
                $('#confirm-modal').hide();
            }
        });
        
        function resetEmpresaForm() {
            $('#empresa-form-title').text('Agregar Nueva Empresa');
            $('#empresa-action').val('add_empresa');
            $('#empresa-id').val('');
            $('#empresa-nombre').val('');
            $('#empresa-estado').prop('checked', true);
            $('#empresa-submit').html('<i class="dashicons dashicons-plus-alt"></i> Agregar Empresa');
            $('#empresa-cancel').hide();
        }
        
        function resetAgenciaForm() {
            $('#agencia-form-title').text('Agregar Nueva Agencia');
            $('#agencia-action').val('add_agencia');
            $('#agencia-id').val('');
            $('#agencia-empresa').val('');
            $('#agencia-nombre').val('');
            $('#agencia-direccion').val('');
            $('#agencia-telefono').val('');
            $('#agencia-estado').prop('checked', true);
            $('#agencia-submit').html('<i class="dashicons dashicons-plus-alt"></i> Agregar Agencia');
            $('#agencia-cancel').hide();
        }
    });
    </script>
    <?php
}

// === CAMPOS DEL CHECKOUT ===
add_action('woocommerce_checkout_fields', 'plugin_despachos_checkout_fields', 101);
function plugin_despachos_checkout_fields($fields) {
    global $wpdb;

    // Obtener empresas activas
    $empresas = $wpdb->get_results("SELECT id, nombre FROM {$wpdb->prefix}empresas_envio_despachos WHERE estado = 1 ORDER BY nombre");
    
    // Obtener configuración del modo de agencia
    $modo_agencia = $wpdb->get_var("SELECT config_value FROM {$wpdb->prefix}plugin_despachos_config WHERE config_key = 'modo_agencia'");
    if (!$modo_agencia) {
        $modo_agencia = 'lista';
    }

    // Preparar opciones de empresas
    $empresas_options = array('' => 'Seleccionar empresa');
    foreach ($empresas as $empresa) {
        $empresas_options[$empresa->id] = $empresa->nombre;
    }

    // === CAMPOS DE ENVÍO CON CONTENEDOR ESTILIZADO ===
    $fields['order']['shipping_info_container'] = array(
        'type' => 'shipping_info_container',
        'label' => '',
        'required' => false,
        'class' => array('shipping-info-container'),
        'priority' => 13,
        'custom_attributes' => array(
            'data-empresas' => json_encode($empresas_options),
            'data-modo-agencia' => $modo_agencia
        )
    );
    
    // === CAMPOS DEL MAPA DE ENTREGA ===
    $fields['order']['delivery_map_container'] = array(
        'type' => 'delivery_map_container',
        'label' => '',
        'required' => false,
        'class' => array('delivery-map-container'),
        'priority' => 20,
    );
    
    // Campos ocultos para coordenadas
    $fields['order']['delivery_latitude'] = array(
        'type' => 'hidden',
        'label' => '',
        'required' => false,
        'class' => array('delivery-latitude-field'),
        'priority' => 21
    );
    
    $fields['order']['delivery_longitude'] = array(
        'type' => 'hidden',
        'label' => '',
        'required' => false,
        'class' => array('delivery-longitude-field'),
        'priority' => 22
    );
    
    $fields['order']['delivery_full_address'] = array(
        'type' => 'hidden',
        'label' => '',
        'required' => false,
        'class' => array('delivery-address-field'),
        'priority' => 23
    );

    return $fields;
}

// === RENDERIZADO DE CAMPOS PERSONALIZADOS ===
add_filter('woocommerce_form_field_shipping_info_container', 'render_shipping_info_container_field', 10, 4);
function render_shipping_info_container_field($field, $key, $args, $value) {
    global $wpdb;
    
    // Obtener datos de las empresas
    $empresas = $wpdb->get_results("SELECT id, nombre FROM {$wpdb->prefix}empresas_envio_despachos WHERE estado = 1 ORDER BY nombre");
    $modo_agencia = $wpdb->get_var("SELECT config_value FROM {$wpdb->prefix}plugin_despachos_config WHERE config_key = 'modo_agencia'");
    if (!$modo_agencia) {
        $modo_agencia = 'lista';
    }
    
    // Preparar opciones de empresas
    $empresas_options = array('' => 'Seleccionar empresa');
    foreach ($empresas as $empresa) {
        $empresas_options[$empresa->id] = $empresa->nombre;
    }
    
    ob_start();
    ?>
    <div class="shipping-info-wrapper" id="shipping-info-wrapper" style="display: none;">
        <div class="shipping-info-header">
            <h3 class="shipping-info-title">
                <i class="fas fa-truck"></i>
                Información de Envío
            </h3>
            <p class="shipping-info-description">Selecciona la empresa y agencia de envío para tu pedido</p>
        </div>
        
        <div class="shipping-info-content">
            <div class="shipping-fields-row" id="shipping-company-fields">
                <div class="shipping-field-group">
                    <label class="shipping-field-label">
                        <span class="label-text">Empresa de envío</span>
                        <span class="required-asterisk">*</span>
                    </label>
                    <div class="shipping-field-wrapper">
                        <select name="billing_empresa_envio" id="billing_empresa_envio" class="shipping-field-select" required>
                            <?php foreach ($empresas_options as $value => $label): ?>
                                <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <i class="fas fa-chevron-down field-icon dropdown-icon"></i>
                    </div>
                </div>
                
                <div class="shipping-field-group">
                    <label class="shipping-field-label">
                        <span class="label-text">Agencia de envío</span>
                        <span class="required-asterisk">*</span>
                    </label>
                    <div class="shipping-field-wrapper">
                        <?php if ($modo_agencia === 'lista'): ?>
                            <select name="billing_agencia_envio" id="billing_agencia_envio" class="shipping-field-select" required>
                                <option value="" disabled selected>Seleccionar agencia</option>
                            </select>
                            <i class="fas fa-chevron-down field-icon dropdown-icon"></i>
                        <?php else: ?>
                            <input type="text" name="billing_agencia_envio" id="billing_agencia_envio" class="shipping-field-input" placeholder="Ingresa el nombre de la agencia" required>
                            <i class="fas fa-building field-icon"></i>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

add_filter('woocommerce_form_field_delivery_map_container', 'render_delivery_map_container_field', 10, 4);
function render_delivery_map_container_field($field, $key, $args, $value) {
    ob_start();
    ?>
    <div class="delivery-map-wrapper" id="delivery-map-wrapper">
        <div class="delivery-map-header">
            <h3 class="delivery-map-title">
                <i class="fas fa-map-marker-alt"></i>
                Seleccionar ubicación de entrega
            </h3>
            <p class="delivery-map-description">Selecciona la ubicación exacta donde deseas recibir tu pedido</p>
        </div>
        
        <div class="delivery-map-content">
            <!-- Botón de ubicación actual -->
            <div class="delivery-map-actions">
                <button type="button" id="use-current-location" class="delivery-btn delivery-btn-primary">
                    <i class="fas fa-location-arrow"></i>
                    <span>Usar mi ubicación actual</span>
                </button>
            </div>

            <!-- Campo de búsqueda con sugerencias -->
            <div class="delivery-search-section">
                <div class="delivery-search-wrapper">
                    <div class="search-input-container">
                        <input type="text" id="address_search" class="delivery-search-input" placeholder="Busca una dirección" autocomplete="off">
                        <div id="search-suggestions" class="search-suggestions" style="display: none;">
                            <!-- Las sugerencias se cargarán aquí dinámicamente -->
                        </div>
                    </div>
                    <button type="button" id="search_button" class="delivery-btn delivery-btn-secondary">
                        <i class="fas fa-search"></i>
                        <span>Buscar</span>
                    </button>
                </div>
            </div>

            <!-- Mapa OpenStreetMap -->
            <div id="delivery-map" class="delivery-map">
                <div id="map-loading" class="map-loading">
                    <div class="loading-spinner">
                        <i class="fas fa-spinner fa-spin"></i>
                    </div>
                    <div class="loading-text">Cargando mapa...</div>
                </div>
            </div>

            <!-- Información de ubicación (OCULTA) -->
            <div id="location-info" class="delivery-location-info" style="display: none;">
                <h4 class="delivery-info-title">Información de ubicación:</h4>
                <div class="delivery-info-grid">
                    <div class="delivery-info-item">
                        <strong>Latitud:</strong> <span id="latitude-display">-</span>
                    </div>
                    <div class="delivery-info-item">
                        <strong>Longitud:</strong> <span id="longitude-display">-</span>
                    </div>
                </div>
                <div class="delivery-info-address">
                    <strong>Dirección completa:</strong> <span id="full-address-display">-</span>
                </div>
            </div>

            <!-- Botón de confirmación -->
            <button type="button" id="confirm-location" class="delivery-btn delivery-btn-confirm">
                <i class="fas fa-check-circle"></i>
                <span>Confirmar ubicación</span>
            </button>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

// === ENQUEUE DE SCRIPTS Y ESTILOS ===
add_action('wp_enqueue_scripts', 'plugin_despachos_enqueue_scripts');
function plugin_despachos_enqueue_scripts() {
    if (is_checkout()) {
        // FontAwesome para iconos
        wp_enqueue_style('fontawesome', 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css');
        
        // Leaflet CSS y JS (OpenStreetMap)
        wp_enqueue_style('leaflet-css', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css');
        wp_enqueue_script('leaflet-js', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), null, true);
        
        // Plugin de búsqueda de direcciones
        wp_enqueue_script('leaflet-control-geocoder', 'https://unpkg.com/leaflet-control-geocoder@3.0.0/dist/Control.Geocoder.js', array('leaflet-js'), null, true);
        wp_enqueue_style('leaflet-control-geocoder-css', 'https://unpkg.com/leaflet-control-geocoder@3.0.0/dist/Control.Geocoder.css');
        
        // Nuestro script personalizado
        wp_enqueue_script('plugin-despachos-checkout', plugin_dir_url(__FILE__) . 'js/plugin-despachos.js', array('jquery', 'leaflet-js', 'leaflet-control-geocoder'), '1.2.0', true);
        
        // Pasar variables a JavaScript
        wp_localize_script('plugin-despachos-checkout', 'pluginDespachosAjax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('plugin_despachos_nonce'),
            'default_lat' => -12.0464, // Lima, Perú por defecto
            'default_lng' => -77.0428
        ));
        
        // Agregar estilos CSS
        add_action('wp_head', 'plugin_despachos_add_styles');
    }
}

function plugin_despachos_add_styles() {
    ?>
    <style>
    /* === ESTILOS PARA INFORMACIÓN DE ENVÍO === */
    .shipping-info-wrapper {
        background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
        border: 1px solid #e1e5e9;
        border-radius: 12px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        margin: 10px 0;
        overflow: hidden;
        transition: all 0.3s ease;
        position: relative;
    }
    
    .shipping-info-wrapper:hover {
        box-shadow: 0 6px 25px rgba(0, 0, 0, 0.12);
        transform: translateY(-2px);
    }
    
    .shipping-info-header {
        background: #007cba;
        color: white;
        padding: 20px 20px 0px 20px;
        position: relative;
        overflow: hidden;
        border-radius: 12px 12px 0 0;
    }
    
    .shipping-info-title {
        margin: 0 0 5px 0;
        font-size: 16px;
        font-weight: 600;
        color: white;
        position: relative;
        z-index: 1;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .shipping-info-description {
        margin: 0;
        font-size: 12px;
        opacity: 1;
        position: relative;
        z-index: 1;
        line-height: 1.4;
    }
    
    .shipping-info-content {
        padding: 0px 20px 20px 20px;
        background: white;
    }
    
    .shipping-fields-row {
        display: flex;
        gap: 15px;
        margin-bottom: 0; 
    }
    
    .shipping-field-group {
        flex: 1;
        position: relative;
    }
    
    .shipping-field-label {
        display: flex;
        align-items: center;
        margin-bottom: 8px;
        font-weight: 600;
        color: #2c3e50;
        font-size: 14px;
        position: relative;
    }
    
    .required-asterisk {
        color: #e74c3c;
        margin-left: 3px;
        font-weight: bold;
        font-size: 14px;
        line-height: 1;
    }
    
    .shipping-field-wrapper {
        position: relative;
        display: flex;
        align-items: center;
    }
    
    .shipping-field-select,
    .shipping-field-input {
        width: 100%;
        padding: 12px 40px 12px 14px;
        border: 1px solid #d0d0d0;
        border-radius: 8px;
        font-size: 14px;
        background: #ffffff;
        color: #2c3e50;
        transition: all 0.3s ease;
        appearance: none;
        -webkit-appearance: none;
        -moz-appearance: none;
    }
    
    .shipping-field-select:focus,
    .shipping-field-input:focus {
        border-color: #007cba;
        box-shadow: 0 0 0 3px rgba(0, 124, 186, 0.1);
        outline: none;
        transform: translateY(-1px);
    }
    
    .field-icon {
        position: absolute;
        right: 14px;
        top: 50%;
        transform: translateY(-50%);
        pointer-events: none;
        color: #7f8c8d;
        font-size: 12px;
        transition: color 0.3s ease;
    }
    
    .shipping-field-select:focus + .field-icon,
    .shipping-field-input:focus + .field-icon {
        color: #007cba;
    }
    
    /* === ESTILOS PARA MAPA DE ENTREGA === */
    .delivery-map-wrapper {
        background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
        border: 1px solid #e1e5e9;
        border-radius: 12px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        margin: 15px 0;
        overflow: hidden;
        transition: all 0.3s ease;
        position: relative;
    }
    
    .delivery-map-wrapper:hover {
        box-shadow: 0 6px 25px rgba(0, 0, 0, 0.12);
        transform: translateY(-2px);
    }
    
    .delivery-map-header {
        background: #007cba;
        color: white;
        padding: 20px 20px 15px 20px;
        position: relative;
        overflow: hidden;
        border-radius: 12px 12px 0 0;
    }
    
    .delivery-map-title {
        margin: 0 0 5px 0;
        font-size: 16px;
        font-weight: 600;
        color: white;
        position: relative;
        z-index: 1;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .delivery-map-description {
        margin: 0;
        font-size: 12px;
        opacity: 0.9;
        position: relative;
        z-index: 1;
        line-height: 1.4;
    }
    
    .delivery-map-content {
        padding: 20px;
        background: white;
    }
    
    .delivery-map-actions {
        margin-bottom: 20px;
    }
    
    .delivery-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 20px;
        border: none;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        text-decoration: none;
        white-space: nowrap;
    }
    
    .delivery-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.2);
    }
    
    .delivery-btn-primary {
        background: #007cba;
        color: white;
    }
    
    .delivery-btn-secondary {
        background: #333;
        color: white;
    }
    
    .delivery-btn-confirm {
        background: #000;
        color: white;
        width: 100%;
        justify-content: center;
        font-size: 16px;
        padding: 15px 20px;
    }
    
    .delivery-search-section {
        margin-bottom: 20px;
    }
    
    .delivery-search-wrapper {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }
    
    .search-input-container {
        flex: 1;
        min-width: 200px;
        position: relative;
    }
    
    .delivery-search-input {
        width: 100%;
        padding: 12px 15px;
        border: 1px solid #d0d0d0;
        border-radius: 8px;
        font-size: 14px;
        background: #ffffff;
        color: #2c3e50;
        transition: all 0.3s ease;
        box-sizing: border-box;
    }
    
    .delivery-search-input:focus {
        outline: none;
        border-color: #007cba;
        box-shadow: 0 0 0 3px rgba(0, 124, 186, 0.1);
        transform: translateY(-1px);
    }
    
    .search-suggestions {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: white;
        border: 1px solid #d0d0d0;
        border-top: none;
        border-radius: 0 0 8px 8px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        z-index: 9999;
        max-height: 300px;
        overflow-y: auto;
        display: none;
    }
    
    .suggestion-item {
        padding: 12px 15px;
        cursor: pointer;
        border-bottom: 1px solid #f0f0f0;
        display: flex;
        align-items: center;
        gap: 10px;
        transition: background-color 0.2s ease;
    }
    
    .suggestion-item:hover {
        background-color: #f8f9fa;
    }
    
    .suggestion-item.active {
        background-color: #e3f2fd;
    }
    
    .delivery-map {
        height: 400px;
        border-radius: 8px;
        margin-bottom: 20px;
        border: 1px solid #d0d0d0;
        background: #f8f9fa;
        position: relative;
        overflow: hidden;
    }
    
    .map-loading {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: #f8f9fa;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        z-index: 1000;
        transition: opacity 0.3s ease;
    }
    
    .map-loading.hidden {
        opacity: 0;
        pointer-events: none;
    }
    
    .loading-spinner {
        font-size: 24px;
        color: #007cba;
        margin-bottom: 10px;
    }
    
    .loading-text {
        font-size: 14px;
        color: #666;
        font-weight: 500;
    }
    
    .delivery-location-info {
        display: none !important;
    }
    
    /* === ANIMACIONES PARA BOTÓN DE UBICACIÓN ACTUAL === */
    .delivery-btn.loading {
        background: #007cba !important;
        color: white !important;
        cursor: not-allowed !important;
        opacity: 0.8;
        transform: scale(0.98);
        transition: all 0.3s ease;
    }
    
    .delivery-btn.loading i {
        animation: spin 1s linear infinite;
    }
    
    .delivery-btn.success {
        background: #28a745 !important;
        color: white !important;
        transform: scale(1.02);
        transition: all 0.3s ease;
    }
    
    .delivery-btn.error {
        background: #dc3545 !important;
        color: white !important;
        transform: scale(0.98);
        transition: all 0.3s ease;
    }
    
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
    
    /* Estilos para el campo de búsqueda con placeholder dinámico */
    .delivery-search-input[style*="font-style: italic"] {
        background: #f8f9fa !important;
        border-color: #007cba !important;
        transition: all 0.3s ease;
    }
    
    /* Responsive */
    @media (max-width: 768px) {
        .shipping-fields-row {
            flex-direction: column;
            gap: 12px;
        }
        
        .delivery-search-wrapper {
            flex-direction: column;
        }
        
        .search-input-container {
            min-width: 100%;
            margin-bottom: 10px;
        }
        
        .delivery-map {
            height: 300px;
        }
    }
    </style>
    <?php
}

// === AJAX HANDLERS ===
add_action('wp_ajax_get_agencias_despachos', 'get_agencias_despachos_ajax');
add_action('wp_ajax_nopriv_get_agencias_despachos', 'get_agencias_despachos_ajax');
function get_agencias_despachos_ajax() {
    check_ajax_referer('plugin_despachos_nonce', 'nonce');
    
    $empresa_id = intval($_POST['empresa_id']);
    
    global $wpdb;
    $agencias = $wpdb->get_results($wpdb->prepare(
        "SELECT id, nombre, direccion, telefono FROM {$wpdb->prefix}agencias_envio_despachos WHERE empresa_id = %d AND estado = 1 ORDER BY nombre",
        $empresa_id
    ));
    
    wp_send_json_success($agencias);
}

add_action('wp_ajax_nominatim_search_despachos', 'nominatim_search_despachos_proxy');
add_action('wp_ajax_nopriv_nominatim_search_despachos', 'nominatim_search_despachos_proxy');
function nominatim_search_despachos_proxy() {
    check_ajax_referer('plugin_despachos_nonce', 'nonce');
    
    $search_term = sanitize_text_field($_POST['search_term']);
    
    if (empty($search_term)) {
        wp_send_json_error('Término de búsqueda requerido');
        return;
    }
    
    $url = add_query_arg(array(
        'format' => 'json',
        'q' => $search_term,
        'limit' => 5,
        'addressdetails' => 1,
        'accept-language' => 'es',
        'extratags' => 1,
        'countrycodes' => 'pe',
        'bounded' => 1,
        'viewbox' => '-81.5,-18.5,-68.5,-0.5'
    ), 'https://nominatim.openstreetmap.org/search');
    
    $response = wp_remote_get($url, array(
        'timeout' => 15,
        'user-agent' => 'PluginDespachos/1.0.0 (WordPress Plugin)'
    ));
    
    if (is_wp_error($response)) {
        wp_send_json_error('Error en la petición: ' . $response->get_error_message());
        return;
    }
    
    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        wp_send_json_error('Error al decodificar respuesta JSON');
        return;
    }
    
    wp_send_json_success($data);
}

add_action('wp_ajax_nominatim_reverse_despachos', 'nominatim_reverse_despachos_proxy');
add_action('wp_ajax_nopriv_nominatim_reverse_despachos', 'nominatim_reverse_despachos_proxy');
function nominatim_reverse_despachos_proxy() {
    check_ajax_referer('plugin_despachos_nonce', 'nonce');
    
    $lat = floatval($_POST['lat']);
    $lng = floatval($_POST['lng']);
    
    // Log para debugging
    error_log("PluginDespachos: Geocodificación inversa para lat=$lat, lng=$lng");
    
    if ($lat == 0 || $lng == 0) {
        error_log("PluginDespachos: Coordenadas inválidas");
        wp_send_json_error('Coordenadas inválidas');
        return;
    }
    
    // Intentar con Nominatim primero
    $url = add_query_arg(array(
        'format' => 'json',
        'lat' => $lat,
        'lon' => $lng,
        'zoom' => 18,
        'addressdetails' => 1,
        'accept-language' => 'es',
        'extratags' => 1
    ), 'https://nominatim.openstreetmap.org/reverse');
    
    error_log("PluginDespachos: URL de geocodificación: $url");
    
    $response = wp_remote_get($url, array(
        'timeout' => 10,
        'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
        'headers' => array(
            'Accept' => 'application/json',
            'Accept-Language' => 'es,es-ES;q=0.9,en;q=0.8',
            'Referer' => home_url()
        )
    ));
    
    // Si Nominatim falla, intentar con una API alternativa
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        error_log("PluginDespachos: Nominatim falló, intentando con API alternativa");
        
        // Usar BigDataCloud API como respaldo
        $backup_url = add_query_arg(array(
            'latitude' => $lat,
            'longitude' => $lng,
            'localityLanguage' => 'es'
        ), 'https://api.bigdatacloud.net/data/reverse-geocode-client');
        
        $response = wp_remote_get($backup_url, array(
            'timeout' => 10,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
        ));
    }
    
    if (is_wp_error($response)) {
        $error_message = $response->get_error_message();
        error_log("PluginDespachos: Error en petición: $error_message");
        wp_send_json_error('Error en la petición: ' . $error_message);
        return;
    }
    
    $response_code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    
    error_log("PluginDespachos: Código de respuesta: $response_code");
    error_log("PluginDespachos: Respuesta: $body");
    
    if ($response_code !== 200) {
        error_log("PluginDespachos: Error HTTP $response_code");
        wp_send_json_error("Error HTTP $response_code");
        return;
    }
    
    $data = json_decode($body, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        $json_error = json_last_error_msg();
        error_log("PluginDespachos: Error JSON: $json_error");
        wp_send_json_error('Error al decodificar respuesta JSON: ' . $json_error);
        return;
    }
    
    if (empty($data)) {
        error_log("PluginDespachos: Respuesta vacía de la API");
        wp_send_json_error('No se encontró información para las coordenadas proporcionadas');
        return;
    }
    
    // Procesar respuesta según la API utilizada
    $processed_data = array();
    
    if (isset($data['display_name'])) {
        // Respuesta de Nominatim
        $processed_data = $data;
    } elseif (isset($data['localityInfo'])) {
        // Respuesta de BigDataCloud
        $locality = $data['localityInfo'];
        $address_parts = array();
        
        if (isset($locality['administrative'][0]['name'])) {
            $address_parts[] = $locality['administrative'][0]['name'];
        }
        if (isset($locality['administrative'][1]['name'])) {
            $address_parts[] = $locality['administrative'][1]['name'];
        }
        if (isset($locality['administrative'][2]['name'])) {
            $address_parts[] = $locality['administrative'][2]['name'];
        }
        
        $processed_data = array(
            'display_name' => implode(', ', $address_parts),
            'address' => array(
                'road' => $locality['administrative'][0]['name'] ?? '',
                'city' => $locality['administrative'][1]['name'] ?? '',
                'state' => $locality['administrative'][2]['name'] ?? '',
                'country' => 'Perú'
            )
        );
    } else {
        // Formato desconocido, usar datos tal como están
        $processed_data = $data;
    }
    
    error_log("PluginDespachos: Geocodificación exitosa: " . print_r($processed_data, true));
    wp_send_json_success($processed_data);
}

// === GUARDADO DE DATOS ===
add_action('woocommerce_checkout_update_order_meta', 'plugin_despachos_save_order_meta');
function plugin_despachos_save_order_meta($order_id) {
    // Guardar datos de envío
    if (!empty($_POST['billing_empresa_envio'])) {
        $empresa_id = sanitize_text_field($_POST['billing_empresa_envio']);
        
        // Obtener el nombre de la empresa
        global $wpdb;
        $empresa_nombre = $wpdb->get_var($wpdb->prepare(
            "SELECT nombre FROM {$wpdb->prefix}empresas_envio_despachos WHERE id = %d",
            $empresa_id
        ));
        
        // Guardar tanto el ID como el nombre
        update_post_meta($order_id, '_billing_empresa_envio_id', $empresa_id);
        update_post_meta($order_id, '_billing_empresa_envio', $empresa_nombre);
    }
    
    if (!empty($_POST['billing_agencia_envio'])) {
        $agencia = sanitize_text_field($_POST['billing_agencia_envio']);
        update_post_meta($order_id, '_billing_agencia_envio', $agencia);
    }
    
    // Guardar datos del mapa
    if (!empty($_POST['delivery_latitude']) && !empty($_POST['delivery_longitude'])) {
        $lat = sanitize_text_field($_POST['delivery_latitude']);
        $lng = sanitize_text_field($_POST['delivery_longitude']);
        $address = !empty($_POST['delivery_full_address']) ? sanitize_text_field($_POST['delivery_full_address']) : '';
        
        update_post_meta($order_id, '_billing_cordenada_latitud', $lat);
        update_post_meta($order_id, '_billing_cordenada_longitud', $lng);
        update_post_meta($order_id, '_billing_direccion_mapa', $address);
    }
}

// === VALIDACIÓN ===
add_action('woocommerce_checkout_process', 'plugin_despachos_validate_checkout');
function plugin_despachos_validate_checkout() {
    // Verificar si se debe mostrar la información de envío
    $departamento = $_POST['rt_ubigeo_departamento'] ?? '';
    $provincia = $_POST['rt_ubigeo_provincia'] ?? '';
    
    // Si se muestra la información de envío, validar que esté completa
    if ($departamento && $departamento !== 'callao' && ($departamento !== 'lima' || $provincia)) {
        if (empty($_POST['billing_empresa_envio'])) {
            wc_add_notice('Por favor selecciona una empresa de envío.', 'error');
        }
        
        if (empty($_POST['billing_agencia_envio'])) {
            wc_add_notice('Por favor selecciona una agencia de envío.', 'error');
        }
    }
}

// === MOSTRAR DATOS EN ADMIN ===
add_action('woocommerce_admin_order_data_after_billing_address', 'plugin_despachos_show_order_meta_admin');
function plugin_despachos_show_order_meta_admin($order) {
    $empresa_id = get_post_meta($order->get_id(), '_billing_empresa_envio', true);
    $agencia = get_post_meta($order->get_id(), '_billing_agencia_envio', true);
    $lat = get_post_meta($order->get_id(), '_billing_cordenada_latitud', true);
    $lng = get_post_meta($order->get_id(), '_billing_cordenada_longitud', true);
    $address = get_post_meta($order->get_id(), '_billing_direccion_mapa', true);
    
    if ($empresa_id || $agencia) {
        echo '<h3>Información de Envío</h3>';
        if ($empresa_id) {
            echo '<p><strong>Empresa:</strong> ' . esc_html($empresa_id) . '</p>';
        }
        if ($agencia) {
            echo '<p><strong>Agencia:</strong> ' . esc_html($agencia) . '</p>';
        }
    }
    
    if ($lat && $lng) {
        echo '<h3>Ubicación de Entrega</h3>';
        echo '<p><strong>Coordenadas:</strong> ' . esc_html($lat) . ', ' . esc_html($lng) . '</p>';
        if ($address) {
            echo '<p><strong>Dirección:</strong> ' . esc_html($address) . '</p>';
        }
    }
}
