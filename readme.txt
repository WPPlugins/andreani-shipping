=== Andreani WooCommerce ===
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Copyright: 2025 Andreani.com
Requires at least: 5.0
Tested up to: 6.8
Stable tag: 1.4.10
Contributors: integracionandreani
Donate link: 
Tags: woocommerce, shipping, andreani, envio, logistica

Plugin oficial de Andreani para envíos en WooCommerce.

== Description ==

Este plugin integra el método de envío de Andreani directamente en tu tienda WooCommerce, permitiendo a tus clientes seleccionar Andreani como opción de entrega durante el proceso de compra.

**Importante:** Este plugin está diseñado exclusivamente para zonas de envío en Argentina.

**Funcionalidades incluidas:**

* Agrega el método de envío "Andreani Envios" en WooCommerce
* Cálculo de tarifas de envío en tiempo real
* Selección de sucursales Andreani para envíos Puerta a Sucursal
* Generación automática de órdenes de envío y etiquetas (solo para clientes corporativos)

**Requisitos previos:**

Antes de configurar el plugin, necesitarás generar tu Credential ID (hash de autenticación) según el tipo de cliente:

* **Clientes PyME:** Genera tu credencial en https://pymes.andreani.com/integraciones/ (selecciona la opción WooCommerce)
* **Clientes Corporativos:** Genera tu credencial en https://corporativo.andreani.com/woocommerce

Una vez generada tu credencial, podrás configurar el método de envío "Andreani Envios" en las opciones de WooCommerce (WooCommerce > Ajustes > Envío > Zonas de envío).

== Installation ==

1. Instale el plugin de Andreani desde el repositorio de WordPress o suba el archivo ZIP manualmente.
2. Active el plugin en la sección de Plugins de WordPress.
3. Genera tu Credential ID según tu tipo de cliente (ver sección de Descripción).
4. Vaya a WooCommerce > Ajustes > Envío > Zonas de envío.
5. Agregue el método de envío "Andreani Envios" a la zona deseada.
6. Configure el método de envío con tu Credential ID y las opciones necesarias.

== External services ==

Este plugin se conecta a las APIs de Andreani para obtener información de envíos, calcular tarifas y gestionar órdenes de envío.

**Servicio:** APIs de Andreani
**Propósito:** Cálculo de tarifas de envío, obtención de información de sucursales y generación de órdenes de envío
**Datos enviados:** 
- Información del producto (peso, dimensiones, valor)
- Código postal de origen y destino
- Credenciales de autenticación del cliente con Andreani
- Datos de la orden de compra (cuando se genera un envío)
- Información del destinatario (nombre, dirección, teléfono, email)

**Cuándo se envían los datos:**
- Durante el cálculo de tarifas de envío en el checkout
- Al consultar sucursales disponibles para envíos a sucursal
- Al generar una orden de envío después de una compra exitosa


**Términos y condiciones:** https://www.andreani.com/terminos-y-condiciones
**Política de privacidad:** https://www.andreani.com/politica-de-privacidad

== Changelog ==

= 1.4.10 =
* Mejora en compatibilidad del selector de sucursales con temas y plugins de checkout personalizados
* Fix: Corrección en reintento de envíos fallidos desde la grilla de envíos
* Detección automática de producto Bigger en configuración de producto

= 1.4.9 =
* Mejoras de rendimiento en la grilla de envíos y configuración del plugin
* Optimización en la carga de productos y órdenes en tiendas con alto volumen

= 1.4.8 =
* Mejora en el diagnóstico de errores al generar envíos
* Fix: Corrección de error en productos sin precio o dimensiones cargadas

= 1.4.7 =
* Nueva configuración de múltiples bultos por producto desde la ficha de producto
* Fix: Corrección de error al agregar productos sin peso o dimensiones al carrito
* Mejoras de interfaz y estilos en configuración

= 1.4.6 =
* Rediseño de la grilla de envíos con carga asíncrona y mejoras visuales
* Nueva opción para volver un envío a estado pendiente
* Mejoras en búsqueda y manejo de direcciones

= 1.4.5 =
* Nueva funcionalidad: Cotizador de envío en páginas de producto
* Mejora: Configuración individual de costo adicional y envío gratis por modo de entrega
* Fix: Correcciones en la visualización de información de cliente

= 1.4.4 =
* Fix: Corrección de duplicación de costos adicionales en el total
* Mejoras de interfaz y estilos en configuración

= 1.4.3 =
* Nueva funcionalidad: Configuración por modo de entrega con costos adicionales personalizados
* Mejoras de interfaz y estilos en configuración

= 1.4.2 =
* Nueva columna "Servicio" en la grilla de envíos
* Mejoras de interfaz y estilos en configuración

= 1.4.1 =
* Nueva funcionalidad para activar y desactivar contratos de forma individual
* Rediseño del selector de contratos en la configuración del método de envío
* Mejoras visuales en el panel de administración

= 1.4.0 =
* Nueva grilla administrativa para gestionar todos los envíos de Andreani desde un solo lugar
* Mejora en la visualización de tracking e información de envíos
* Mejoras internas de rendimiento y estabilidad

= 1.3.0 =
* Nueva funcionalidad: Configuración de monto mínimo personalizado para envío gratis por método de envío
* Nueva herramienta administrativa: Botón para refrescar contratos corporativos vía AJAX sin recargar la página
* Mejoras en la interfaz de administración con mejor feedback visual y estados de carga
* Optimización en el manejo de contratos Andreani con validación mejorada

= 1.2.0 =
* Detección automática del tipo de cliente (Pyme/Corporativo) al validar credenciales
* Nueva opción para configurar envíos gratuitos a partir de un monto mínimo
* Modo debug: registro de logs en WooCommerce > Estado > Logs para diagnóstico
* Mejoras en la interfaz de configuración del plugin

= 1.1.0 =
* Versión inicial publicada en el repositorio de WordPress
