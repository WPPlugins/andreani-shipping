<?php
/**
 * Template: Metabox de tracking Andreani
 *
 * @package AndreaniPlugin
 * @var array $data Datos del envio
 */

defined( 'ABSPATH' ) || exit;

$status_classes = array(
	'success' => 'andreani-metabox--success',
	'error'   => 'andreani-metabox--error',
);

$status_class = isset( $status_classes[ $data['status'] ] ) ? $status_classes[ $data['status'] ] : '';
$type_info    = Andreani_Client_Type::from_id( $data['client_type'] );
$type_label   = $type_info ? $type_info->short_label() : 'Pyme';
$type_class = $type_info
	? $type_info->display( 'badge_css_class' ) . ' andreani-badge--' . $type_info->display( 'badge_css_suffix' )
	: 'andr-badge--pyme andreani-badge--pyme';
?>
<div class="andreani-metabox <?php echo esc_attr( $status_class ); ?>">

	<?php if ( ! empty( $data['api_failure'] ) ) : ?>
		<div class="andreani-metabox__api-down" role="status">
			<span class="dashicons dashicons-warning"></span>
			<?php esc_html_e( 'Datos en línea no disponibles. Mostrando información local.', 'andreani-shipping' ); ?>
		</div>
	<?php endif; ?>

	<div class="andreani-metabox__header">
		<span class="andreani-metabox__status"><?php echo esc_html( $data['status_label'] ); ?></span>
		<div class="andreani-metabox__badges">
			<span class="andr-badge andreani-badge <?php echo esc_attr( $type_class ); ?>"><?php echo esc_html( $type_label ); ?></span>
			<?php if ( isset( $data['source'] ) && 'api' === $data['source'] ) : ?>
				<span class="andreani-metabox__online-badge" title="<?php esc_attr_e( 'Datos sincronizados con el back', 'andreani-shipping' ); ?>">
					<span class="dashicons dashicons-cloud-saved"></span>
					<?php esc_html_e( 'En línea', 'andreani-shipping' ); ?>
				</span>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( 'error' === $data['status'] && ! empty( $data['last_error'] ) ) : ?>
		<div class="andreani-metabox__error andreani-metabox__error--collapsed">
			<button type="button" class="andreani-metabox__error-toggle">
				<span class="dashicons dashicons-warning"></span>
				<strong><?php esc_html_e( 'Último error', 'andreani-shipping' ); ?></strong>
				<span class="andreani-metabox__error-arrow dashicons dashicons-arrow-down-alt2"></span>
			</button>
			<div class="andreani-metabox__error-body">
				<code class="andreani-metabox__error-message"><?php echo esc_html( $data['last_error'] ); ?></code>
				<button type="button" class="andreani-metabox__error-copy" data-copy-text="<?php echo esc_attr( $data['last_error'] ); ?>">
					<span class="dashicons dashicons-clipboard"></span>
					<?php esc_html_e( 'Copiar error', 'andreani-shipping' ); ?>
				</button>
				<?php if ( ! empty( $data['last_error_body'] ) ) : ?>
					<div class="andreani-metabox__error-body-section">
						<strong><?php esc_html_e( 'Body enviado', 'andreani-shipping' ); ?></strong>
						<pre class="andreani-metabox__error-body-json"><?php echo esc_html( $data['last_error_body'] ); ?></pre>
						<button type="button" class="andreani-metabox__error-copy" data-copy-text="<?php echo esc_attr( $data['last_error_body'] ); ?>">
							<span class="dashicons dashicons-clipboard"></span>
							<?php esc_html_e( 'Copiar body', 'andreani-shipping' ); ?>
						</button>
					</div>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $data['can_retry'] ) && ! empty( $data['last_error'] ) ) :
		$edit_url = add_query_arg(
			array(
				'page' => 'andreani-shipping',
				's'    => $data['order_id'],
				'open' => $data['order_id'],
			),
			admin_url( 'admin.php' )
		);
	?>
		<a href="<?php echo esc_url( $edit_url ); ?>"
		   target="_blank"
		   rel="noopener noreferrer"
		   class="button button-primary andreani-metabox__edit-recipient">
			<span class="dashicons dashicons-edit"></span>
			<?php esc_html_e( 'Editar destinatario en la grilla', 'andreani-shipping' ); ?>
			<span class="dashicons dashicons-external"></span>
		</a>
	<?php endif; ?>

	<?php if ( ! empty( $data['identifier'] ) ) : ?>
		<div class="andreani-metabox__tracking">
			<label><?php echo esc_html( $data['identifier_label'] ); ?></label>
			<div class="andreani-metabox__tracking-value">
				<code class="andreani-copy-number" data-copy-text="<?php echo esc_attr( $data['identifier'] ); ?>" title="<?php esc_attr_e( 'Click para copiar', 'andreani-shipping' ); ?>">
					<?php echo esc_html( $data['identifier'] ); ?>
				</code>
				<?php if ( ! empty( $data['tracking_number'] ) ) : ?>
					<a href="https://www.andreani.com/envio/<?php echo esc_attr( rawurlencode( $data['tracking_number'] ) ); ?>"
					   target="_blank"
					   rel="noopener noreferrer"
					   class="andreani-metabox__track-link"
					   title="<?php esc_attr_e( 'Ver seguimiento', 'andreani-shipping' ); ?>">
						<span class="dashicons dashicons-external"></span>
					</a>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $data['sucursal'] ) ) : ?>
		<div class="andreani-metabox__sucursal">
			<label><?php esc_html_e( 'Sucursal retiro', 'andreani-shipping' ); ?></label>
			<span><?php echo esc_html( $data['sucursal'] ); ?></span>
		</div>
	<?php endif; ?>

	<div class="andreani-metabox__actions">
		<?php if ( $data['can_download'] ) : ?>
			<button type="button"
					class="button andreani-download-label"
					data-order-id="<?php echo esc_attr( $data['order_id'] ); ?>"
					data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
					data-action="andreani_get_etiqueta"
					data-nonce="<?php echo esc_attr( wp_create_nonce( 'andreani_get_etiqueta' ) ); ?>">
				<span class="dashicons dashicons-media-document"></span>
				<?php esc_html_e( 'Etiqueta', 'andreani-shipping' ); ?>
			</button>
		<?php endif; ?>

		<?php if ( $data['can_retry'] ) : ?>
			<button type="button"
					class="button andreani-retry"
					data-order-id="<?php echo esc_attr( $data['order_id'] ); ?>"
					data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
					data-action="andreani_retry_order"
					data-nonce="<?php echo esc_attr( wp_create_nonce( 'andreani_retry_order' ) ); ?>">
				<span class="dashicons dashicons-update"></span>
				<?php esc_html_e( 'Reintentar', 'andreani-shipping' ); ?>
			</button>
		<?php endif; ?>

		<?php if ( 'success' === $data['status'] ) :
			$portal_url = $type_info ? $type_info->historial_url() : ANDREANI_PYME_HISTORIAL_URL;
		?>
			<a href="<?php echo esc_url( $portal_url ); ?>"
			   target="_blank"
			   rel="noopener noreferrer"
			   class="button">
				<span class="dashicons dashicons-admin-site-alt3"></span>
				<?php esc_html_e( 'Ver en Andreani', 'andreani-shipping' ); ?>
			</a>
		<?php endif; ?>
	</div>

	<div class="andreani-metabox__footer">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=andreani-shipping' ) ); ?>" target="_blank">
			<?php esc_html_e( 'Ver todos los envios', 'andreani-shipping' ); ?> &rarr;
		</a>
	</div>
</div>
