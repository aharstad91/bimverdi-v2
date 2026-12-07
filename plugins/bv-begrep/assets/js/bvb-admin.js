jQuery(function ($) {
	var $s = $('#bvb-hent-status'), $k = $('#bvb-kandidater');

	function fyll(d) {
		$('#bvb_kort').val(d.tekst);
		$('#bvb_kilde_id').val(String(d.kilde_id));
		$('#bvb_kilde_url').val(d.url);
		$('#bvb_kilde_tittel').val(d.tittel);
		$('#bvb_lisens').val(d.lisens);
		$('#bvb_hentet').val(d.hentet);
		var html = '<p>' + $('<div>').text(d.tekst_lang || '').html() + '</p>';
		var ed = window.tinymce && tinymce.get('content');
		if (d.tekst_lang && ed && !ed.getContent()) { ed.setContent(html); }
		else if (d.tekst_lang && !$('#content').val()) { $('#content').val(d.tekst_lang); }
		$s.empty().append('Hentet fra ', $('<b>').text(d.kilde), ' – ',
			$('<a target="_blank" rel="noopener">').attr('href', d.url).text('sjekk «' + d.tittel + '»'),
			'. Les over før du lagrer.');
	}

	function visKandidater(liste, kilde) {
		$k.empty().append($('<p>').append($('<strong>').text('Velg riktig treff fra ' + kilde + ':')));
		var $ul = $('<ul class="bvb-kand">');
		liste.forEach(function (d) {
			var $li = $('<li>');
			$li.append($('<strong>').text(d.navn), ' ',
				$('<span class="bvb-kand-meta">').text(d.type + (d.ordbok ? ' · ' + d.ordbok : '')));
			$li.append($('<p>').text(d.tekst || '(ingen definisjon)'));
			var $bruk = $('<button type="button" class="button button-primary">').text('Bruk denne');
			if (!d.tekst) { $bruk.prop('disabled', true); }
			$bruk.on('click', function () { fyll(d); $k.empty(); });
			$li.append($bruk, ' ', $('<a target="_blank" rel="noopener" class="button">').attr('href', d.url).text('Åpne i kilden'));
			$ul.append($li);
		});
		$k.append($ul);
	}

	$('#bvb-hent').on('click', function (e) {
		e.preventDefault();
		var full = $.trim(($('#bvb_fullt_navn').val() || '').replace(/\s*\(.*?\)\s*/g, ' '));
		var q = $('#bvb_oppslag').val() || full || $('#title').val();
		var $valg = $('#bvb-hent-kilde option:selected');
		var kildenavn = $.trim($valg.text().replace(' (auto)', ''));
		var bsdd = $.inArray($valg.data('metode'), ['bsdd', 'datakatalog']) !== -1;
		$k.empty();
		$s.text(bsdd ? 'Søker i ' + kildenavn + ' …' : 'Henter …');
		$.post(ajaxurl, { action: bsdd ? 'bvb_kandidater' : 'bvb_hent', nonce: BVB.nonce, post_id: BVB.post_id, q: q, kilde: $valg.val() })
			.done(function (r) {
				if (!r || !r.success) { $s.text((r && r.data) || 'Fant ingenting.'); return; }
				if (bsdd) { $s.text(r.data.length + ' treff for «' + q + '».'); visKandidater(r.data, kildenavn); }
				else { fyll(r.data); }
			})
			.fail(function () { $s.text('Feil ved henting.'); });
	});
});
