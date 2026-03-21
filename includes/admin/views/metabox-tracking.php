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
$type_label   = 'corporativo' === $data['client_type'] ? 'Corpo' : 'Pyme';
$type_class   = 'corporativo' === $data['client_type'] ? 'andreani-badge--corpo' : 'andreani-badge--pyme';
?>
<div class="andreani-metabox <?php echo esc_attr( $status_class ); ?>">

	<div class="andreani-metabox__header">
		<span class="andreani-metabox__status"><?php echo esc_html( $data['status_label'] ); ?></span>
		<span class="andreani-badge <?php echo esc_attr( $type_class ); ?>"><?php echo esc_html( $type_label ); ?></span>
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
			$portal_url = 'corporativo' === $data['client_type']
				? ANDREANI_CORPO_HISTORIAL_URL
				: ANDREANI_PYME_HISTORIAL_URL;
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

<style>
.andreani-metabox {
	margin: -6px -12px -12px;
	padding: 12px;
	border-top: 3px solid #c3c4c7;
}

.andreani-metabox--success {
	border-top-color: #00a32a;
}

.andreani-metabox--error {
	border-top-color: #d63638;
}

.andreani-metabox__header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	margin-bottom: 12px;
	padding-bottom: 8px;
	border-bottom: 1px solid #f0f0f1;
}

.andreani-metabox__status {
	font-weight: 600;
	font-size: 13px;
}

.andreani-metabox--success .andreani-metabox__status {
	color: #00a32a;
}

.andreani-metabox--error .andreani-metabox__status {
	color: #d63638;
}

.andreani-badge {
	display: inline-block;
	padding: 2px 6px;
	border-radius: 3px;
	font-size: 10px;
	font-weight: 600;
	text-transform: uppercase;
}

.andreani-badge--corpo {
	background: #e7f3ff;
	color: #0073aa;
}

.andreani-badge--pyme {
	background: #fcf0e3;
	color: #9a4e00;
}

.andreani-metabox__tracking,
.andreani-metabox__sucursal {
	margin-bottom: 10px;
}

.andreani-metabox__tracking label,
.andreani-metabox__sucursal label {
	display: block;
	font-size: 11px;
	color: #646970;
	margin-bottom: 4px;
}

.andreani-metabox__tracking-value {
	display: flex;
	align-items: center;
	gap: 6px;
}

.andreani-metabox__tracking-value code {
	background: #f0f0f1;
	padding: 4px 8px;
	border-radius: 3px;
	font-size: 12px;
	cursor: pointer;
	transition: background 0.2s;
	flex: 1;
}

.andreani-metabox__tracking-value code:hover {
	background: #dcdcde;
}

.andreani-metabox__track-link {
	color: #2271b1;
	text-decoration: none;
}

.andreani-metabox__track-link:hover {
	color: #135e96;
}

.andreani-metabox__track-link .dashicons {
	font-size: 16px;
	width: 16px;
	height: 16px;
}

.andreani-metabox__sucursal span {
	display: block;
	font-size: 12px;
	background: #f6f7f7;
	padding: 6px 8px;
	border-radius: 3px;
	word-break: break-word;
}

.andreani-metabox__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	margin: 12px 0;
}

.andreani-metabox__actions .button {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	font-size: 12px;
	padding: 0 8px;
	height: 28px;
}

.andreani-metabox__actions .dashicons {
	font-size: 14px;
	width: 14px;
	height: 14px;
}

.andreani-metabox__footer {
	margin-top: 12px;
	padding-top: 10px;
	border-top: 1px solid #f0f0f1;
	text-align: center;
}

.andreani-metabox__footer a {
	font-size: 12px;
	text-decoration: none;
	color: #646970;
}

.andreani-metabox__footer a:hover {
	color: #2271b1;
}

.andreani-metabox__error-body-section {
	margin-top: 8px;
	padding-top: 8px;
	border-top: 1px dashed #dcdcde;
}

.andreani-metabox__error-body-section strong {
	display: block;
	font-size: 11px;
	color: #646970;
	margin-bottom: 4px;
}

.andreani-metabox__error-body-json {
	background: #f6f7f7;
	border: 1px solid #dcdcde;
	border-radius: 3px;
	padding: 8px;
	font-size: 11px;
	line-height: 1.4;
	max-height: 200px;
	overflow: auto;
	white-space: pre;
	word-break: break-all;
	margin: 4px 0 6px;
}
</style>
