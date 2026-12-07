/* global jQuery */
(function ($) {
	'use strict';

	$(function () {
		var $filter = $('#bimverdi-cpv-filter');
		var $rows = $('.bimverdi-cpv-row');

		// Filtrer rader basert på fritekst.
		$filter.on('input', function () {
			var term = $(this).val().toLowerCase().trim();
			$rows.each(function () {
				var $row = $(this);
				var hay = ($row.data('label') || '') + ' ' + ($row.data('code') || '');
				if (term === '' || hay.indexOf(term) !== -1) {
					$row.removeClass('bimverdi-hidden');
				} else {
					$row.addClass('bimverdi-hidden');
				}
			});

			// Skjul grupper uten synlige rader.
			$('.bimverdi-cpv-group').each(function () {
				var $group = $(this);
				var visible = $group.find('.bimverdi-cpv-row:not(.bimverdi-hidden)').length;
				$group.toggle(visible > 0);
			});
		});

		// Velg alle synlige.
		$('#bimverdi-select-all').on('click', function () {
			$rows.not('.bimverdi-hidden').find('input[type="checkbox"]').prop('checked', true);
		});

		// Fjern alle synlige.
		$('#bimverdi-deselect-all').on('click', function () {
			$rows.not('.bimverdi-hidden').find('input[type="checkbox"]').prop('checked', false);
		});

		// Tilbakestill til standardvalg (45, 71, 70, 72 hovedkoder).
		$('#bimverdi-restore-defaults').on('click', function () {
			var defaults = ['45000000', '71000000', '70000000', '72000000'];
			$rows.find('input[type="checkbox"]').prop('checked', false);
			defaults.forEach(function (code) {
				$('.bimverdi-cpv-row[data-code="' + code + '"]').find('input[type="checkbox"]').prop('checked', true);
			});
		});
	});
})(jQuery);
