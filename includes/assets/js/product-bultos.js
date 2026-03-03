/**
 * Andreani — Repeater de bultos adicionales en ficha de producto
 */
(function ($) {
	'use strict';

	var $toggle  = $('#andreani-bultos-toggle');
	var $content = $('#andreani-bultos-content');
	var $list    = $('#andreani-bultos-list');
	var tmpl     = wp.template('andreani-bulto-row');

	// Toggle mostrar/ocultar
	$toggle.on('change', function () {
		if (this.checked) {
			$content.addClass('active');
		} else {
			$content.removeClass('active');
			// Limpiar bultos al desactivar
			$list.empty();
		}
	});

	function reindex() {
		$list.find('.andreani-bulto-row').each(function (i) {
			$(this).attr('data-index', i);
			$(this).find('.andreani-bulto-label').text('Bulto ' + (i + 1));
		});
	}

	$('#andreani-add-bulto').on('click', function () {
		var count = $list.find('.andreani-bulto-row').length;
		var html = tmpl({ index: count, number: count + 1 });
		$list.append(html);
	});

	$list.on('click', '.andreani-remove-bulto', function () {
		$(this).closest('.andreani-bulto-row').remove();
		reindex();

		// Si no quedan bultos, desactivar el toggle
		if ($list.find('.andreani-bulto-row').length === 0) {
			$toggle.prop('checked', false).trigger('change');
		}
	});

})(jQuery);
