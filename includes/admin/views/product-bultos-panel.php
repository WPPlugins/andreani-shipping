<?php
/**
 * Panel de bultos adicionales - Vista para el tab Envío del producto
 *
 * @package AndreaniPlugin
 * @var array $bultos Bultos adicionales existentes
 */

defined( 'ABSPATH' ) || exit;

$wc_weight_unit    = get_option( 'woocommerce_weight_unit', 'kg' );
$wc_dimension_unit = get_option( 'woocommerce_dimension_unit', 'cm' );
$has_bultos        = ! empty( $bultos );
?>

<div class="andreani-bultos-panel">
	<?php wp_nonce_field( 'andreani_save_bultos', Andreani_Product_Bultos::NONCE_KEY ); ?>

	<div class="andreani-bultos-toggle-field">
		<label for="andreani-bultos-toggle">
			<input type="checkbox" id="andreani-bultos-toggle" <?php checked( $has_bultos ); ?>>
			<?php esc_html_e( 'Este producto se envía en múltiples bultos', 'andreani-shipping' ); ?>
		</label>
		<img src="<?php echo esc_url( ANDREANI_PLUGIN_URL . 'includes/assets/img/andreani.png' ); ?>" alt="Andreani" class="andreani-bultos-logo">
	</div>

	<div id="andreani-bultos-content" class="<?php echo $has_bultos ? 'active' : ''; ?>">
		<div class="andreani-bultos-help">
			<?php esc_html_e( 'El bulto principal usa el peso y dimensiones de arriba. Cada fila de abajo representa un bulto adicional.', 'andreani-shipping' ); ?>
		</div>

		<div id="andreani-bultos-list">
			<?php if ( $has_bultos ) : ?>
				<?php foreach ( $bultos as $i => $bulto ) : ?>
					<div class="andreani-bulto-row" data-index="<?php echo esc_attr( $i ); ?>">
						<span class="andreani-bulto-label"><?php printf( esc_html__( 'Bulto %d', 'andreani-shipping' ), $i + 1 ); ?></span>
						<label>
							<?php printf( esc_html__( 'Ancho (%s)', 'andreani-shipping' ), esc_html( $wc_dimension_unit ) ); ?>
							<input type="number" name="andreani_bulto_width[]" value="<?php echo esc_attr( $bulto['width'] ); ?>" step="any" min="0">
						</label>
						<label>
							<?php printf( esc_html__( 'Alto (%s)', 'andreani-shipping' ), esc_html( $wc_dimension_unit ) ); ?>
							<input type="number" name="andreani_bulto_height[]" value="<?php echo esc_attr( $bulto['height'] ); ?>" step="any" min="0">
						</label>
						<label>
							<?php printf( esc_html__( 'Largo (%s)', 'andreani-shipping' ), esc_html( $wc_dimension_unit ) ); ?>
							<input type="number" name="andreani_bulto_length[]" value="<?php echo esc_attr( $bulto['length'] ); ?>" step="any" min="0">
						</label>
						<label>
							<?php printf( esc_html__( 'Peso (%s)', 'andreani-shipping' ), esc_html( $wc_weight_unit ) ); ?>
							<input type="number" name="andreani_bulto_weight[]" value="<?php echo esc_attr( $bulto['weight'] ); ?>" step="any" min="0">
						</label>
						<button type="button" class="button andreani-remove-bulto" title="<?php esc_attr_e( 'Eliminar bulto', 'andreani-shipping' ); ?>">&times;</button>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>

		<button type="button" class="button andreani-add-bulto" id="andreani-add-bulto">
			+ <?php esc_html_e( 'Agregar bulto', 'andreani-shipping' ); ?>
		</button>
	</div>
</div>

<script type="text/html" id="tmpl-andreani-bulto-row">
	<div class="andreani-bulto-row" data-index="{{data.index}}">
		<span class="andreani-bulto-label"><?php esc_html_e( 'Bulto', 'andreani-shipping' ); ?> {{data.number}}</span>
		<label>
			<?php printf( esc_html__( 'Ancho (%s)', 'andreani-shipping' ), esc_html( $wc_dimension_unit ) ); ?>
			<input type="number" name="andreani_bulto_width[]" value="" step="any" min="0">
		</label>
		<label>
			<?php printf( esc_html__( 'Alto (%s)', 'andreani-shipping' ), esc_html( $wc_dimension_unit ) ); ?>
			<input type="number" name="andreani_bulto_height[]" value="" step="any" min="0">
		</label>
		<label>
			<?php printf( esc_html__( 'Largo (%s)', 'andreani-shipping' ), esc_html( $wc_dimension_unit ) ); ?>
			<input type="number" name="andreani_bulto_length[]" value="" step="any" min="0">
		</label>
		<label>
			<?php printf( esc_html__( 'Peso (%s)', 'andreani-shipping' ), esc_html( $wc_weight_unit ) ); ?>
			<input type="number" name="andreani_bulto_weight[]" value="" step="any" min="0">
		</label>
		<button type="button" class="button andreani-remove-bulto" title="<?php esc_attr_e( 'Eliminar bulto', 'andreani-shipping' ); ?>">&times;</button>
	</div>
</script>
