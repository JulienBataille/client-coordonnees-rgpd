/**
 * Coordonnées & RGPD - Admin JS
 */
jQuery(document).ready(function($) {

    var currentValues = {};

    // ==================== ONGLETS ====================

    function activateTab(target) {
        var $tab = $('.nav-tab[href="' + target + '"]');
        if (!$tab.length) return false;

        $('.nav-tab').removeClass('nav-tab-active');
        $tab.addClass('nav-tab-active');
        $('.tab-content').removeClass('active');
        $(target).addClass('active');

        // Bouton du formulaire principal : seulement sur ses onglets
        $('#submit-main').toggle(String($tab.data('main')) === '1');

        // Retour sur le même onglet après enregistrement (options.php redirige vers _wp_http_referer)
        $('input[name="_wp_http_referer"]').each(function() {
            $(this).val(String($(this).val()).split('#')[0] + target);
        });
        $('#ccrgpd-rescan input[name="ccrgpd_tab"]').val(target.substring(1));

        try { sessionStorage.setItem('ccrgpd_tab', target); } catch (e) {}
        if (window.history && history.replaceState) {
            history.replaceState(null, '', window.location.pathname + window.location.search + target);
        }
        return true;
    }

    $('.nav-tab').on('click', function(e) {
        e.preventDefault();
        activateTab($(this).attr('href'));
    });

    $(document).on('click', '.ccrgpd-goto', function(e) {
        e.preventDefault();
        activateTab($(this).attr('href'));
        $('html, body').animate({ scrollTop: 0 }, 200);
    });

    var initial = window.location.hash;
    if (!initial || !$('.nav-tab[href="' + initial + '"]').length) {
        try { initial = sessionStorage.getItem('ccrgpd_tab'); } catch (e) { initial = null; }
    }
    if (!initial || !activateTab(initial)) {
        activateTab('#tab-conformite');
    }

    // ==================== PROFIL ET CLIENTÈLE ====================

    function applyProfile() {
        var profile = $('#client_profile').val() || '';
        $('[data-profiles]').each(function() {
            var list = String($(this).attr('data-profiles')).split(',');
            $(this).toggle(list.indexOf(profile) !== -1);
        });
        $('[data-b2c]').toggle($('input[name="client_b2c"]').is(':checked'));
    }
    $('#client_profile, input[name="client_b2c"]').on('change', applyProfile);
    applyProfile();

    // ==================== HÉBERGEUR ====================

    $('#ccrgpd_host_mode').on('change', function() {
        $('.ccrgpd-host-custom').toggle(this.value === 'custom');
    });

    // ==================== HORAIRES ====================

    function applyClosed(input) {
        var $tr = $(input).closest('tr');
        $tr.toggleClass('is-closed', input.checked);
        $tr.find('input[type="time"]').prop('disabled', input.checked);
    }
    $(document).on('change', '.ccrgpd-hours__closed', function() { applyClosed(this); });
    $('.ccrgpd-hours__closed').each(function() { applyClosed(this); });

    // ==================== DURÉE PERSONNALISÉE ====================

    $(document).on('change', '.ccrgpd-retention-key', function() {
        $(this).closest('.ccrgpd-retention').find('.ccrgpd-retention-custom').toggle(this.value === 'custom');
    });

    // ==================== RÉPÉTEURS (sous-traitants, traitements hors formulaire) ====================

    var presets = {
        newsletter: {
            name: 'Newsletter',
            data: 'Adresse e-mail',
            purpose: 'Vous envoyer notre newsletter',
            legal_basis: 'consent',
            retention: 'until_unsubscribe',
            recipients: 'Service communication',
            third_party: 'Brevo (Sendinblue SAS)'
        },
        booking: {
            name: 'Réservation en ligne',
            data: 'Nom, prénom, adresse e-mail, téléphone, détails de la réservation',
            purpose: 'Traiter votre réservation',
            legal_basis: 'contract',
            retention: '3_years',
            recipients: 'Service réservation',
            third_party: 'Prestataire de réservation (à préciser)'
        },
        appointment: {
            name: 'Prise de rendez-vous en ligne',
            data: 'Nom, prénom, adresse e-mail, téléphone, motif du rendez-vous',
            purpose: 'Gérer vos rendez-vous',
            legal_basis: 'precontractual',
            retention: '3_years',
            recipients: '',
            third_party: 'Outil de prise de rendez-vous (à préciser)'
        },
        gbp_chat: {
            name: 'Messagerie de la fiche Google',
            data: 'Nom affiché, contenu des messages',
            purpose: 'Répondre aux messages envoyés depuis notre fiche Google',
            legal_basis: 'legitimate_interest',
            retention: '1_year',
            recipients: '',
            third_party: 'Google Ireland Ltd / Google LLC'
        }
    };

    $(document).on('click', '.ccrgpd-add-row', function() {
        var target = $(this).data('target');
        var tpl = document.getElementById('tpl-' + target);
        if (!tpl) return;
        var index = String(Date.now()) + Math.floor(Math.random() * 1000);
        var $row = $(tpl.innerHTML.replace(/__i__/g, index));
        var $container = target === 'manual' ? $('.ccrgpd-manual-list') : $('[data-repeater="' + target + '"] tbody');
        $container.append($row);

        var preset = presets[$(this).data('preset')];
        if (preset) {
            $.each(preset, function(field, value) {
                $row.find('[data-field="' + field + '"]').val(value);
            });
        }
        $row.find('.ccrgpd-retention-key').trigger('change');
        $row.find('input[type="text"]').first().trigger('focus');
    });

    $(document).on('click', '.ccrgpd-remove-row', function() {
        $(this).closest('tr, .rgpd-manual').remove();
    });

    // ==================== ACCORDÉON RGPD ====================

    $(document).on('click', '.rgpd-form-header', function(e) {
        if ($(e.target).closest('.toggle, input, select, textarea, button').length) return;
        $(this).closest('.rgpd-form').toggleClass('open');
    });

    $(document).on('change', '.rgpd-form .toggle input', function() {
        $(this).closest('.rgpd-form').toggleClass('enabled', this.checked);
    });

    // ==================== COPIE DES SHORTCODES ====================

    $(document).on('click', '.ccrgpd-copy', function() {
        var $el = $(this);
        if (navigator.clipboard) {
            navigator.clipboard.writeText($el.text()).then(function() {
                $el.addClass('is-copied');
                setTimeout(function() { $el.removeClass('is-copied'); }, 1200);
            });
        }
    });

    // ==================== ONGLET SEO ====================

    $('#ccrgpd_sync').on('change', function() {
        $('.ccrgpd-seo-identity input').prop('disabled', this.checked);
    });
    $('.ccrgpd-use-logo').on('click', function() {
        $('#seopress_social_knowledge_img').val($(this).data('url'));
    });

    // ==================== FORME JURIDIQUE "AUTRE" ====================

    function toggleFormeAutre() {
        $('#forme_autre_wrap').toggle($('#client_forme_juridique').val() === 'Autre');
    }
    $('#client_forme_juridique').on('change', toggleFormeAutre);
    toggleFormeAutre();

    // ==================== IMPORT SIRET ====================

    function esc(s) {
        return $('<div>').text(s == null ? '' : String(s)).html();
    }

    function getStatus(field, newVal) {
        var current = currentValues[field] || '';
        if (!newVal) return { cls: '', txt: '' };
        if (!current) return { cls: 'status-new', txt: '← nouveau' };
        if (current === newVal) return { cls: 'status-existing', txt: '✓ identique' };
        return {
            cls: 'status-replace',
            txt: '⚠️ remplace: ' + current.substring(0, 30) + (current.length > 30 ? '...' : '')
        };
    }

    $('#btn-search-siret').on('click', function(e) {
        e.preventDefault();

        var siret = $('#siret_search').val().replace(/\s/g, '');
        if (siret.length < 9) {
            $('#siret-result').html('<div class="siret-result error"><p>⚠️ Veuillez entrer un SIRET ou SIREN valide (minimum 9 chiffres)</p></div>');
            return;
        }

        $('#siret-spinner').addClass('active');
        $('#btn-search-siret').prop('disabled', true);

        $.post(ccrgpd.ajax_url, { action: 'ccrgpd_get_current', nonce: ccrgpd.nonce }, function(response) {
            if (response.success) {
                currentValues = response.data;
            }

            $.post(ccrgpd.ajax_url, { action: 'ccrgpd_search_siret', nonce: ccrgpd.nonce, siret: siret }, function(r) {
                $('#siret-spinner').removeClass('active');
                $('#btn-search-siret').prop('disabled', false);

                if (!r.success) {
                    $('#siret-result').html('<div class="siret-result error"><p>❌ ' + esc(r.data) + '</p></div>');
                    return;
                }

                var d = r.data;
                var html = '<div class="siret-result success">';
                html += '<h4>✅ ' + esc(d.raison_sociale) + '</h4>';
                // Contrôle visuel : bien la bonne structure ? (inversion de SIREN, homonyme...)
                html += '<p class="import-identity"><strong>' + esc(d.forme_juridique || '?') + '</strong>, activité NAF <strong>' + esc(d.activite || '?') + '</strong>, ' + esc(d.etat || '') + '. Vérifiez qu\'il s\'agit bien du client avant d\'importer.</p>';
                var otherEntity = currentValues.client_siren && d.siren && currentValues.client_siren.replace(/\s/g, '') !== d.siren;
                if (otherEntity) {
                    html += '<div class="notice notice-warning inline" style="margin:10px 0;padding:8px 12px">⚠️ SIREN différent de celui enregistré (' + esc(currentValues.client_siren) + ') : vérifiez le responsable de publication avant d\'importer, le capital actuel n\'est pas repris.</div>';
                }

                html += '<div class="import-preview"><table>';
                var fields = [
                    { key: 'client_raison_sociale', label: 'Raison sociale', val: d.raison_sociale },
                    { key: 'client_forme_juridique', label: 'Forme juridique', val: d.forme_juridique },
                    { key: 'client_profile', label: 'Profil', val: d.profile, display: d.profile ? (ccrgpd.profiles[d.profile] || d.profile) : '' },
                    { key: 'client_address_siege', label: 'Adresse siège', val: d.adresse_siege },
                    { key: 'client_siret', label: 'SIRET', val: d.siret },
                    { key: 'client_siren', label: 'SIREN', val: d.siren },
                    { key: 'client_tva', label: 'TVA Intracommunautaire', val: d.tva },
                    { key: 'client_rcs', label: 'RCS', val: d.rcs }
                ];
                for (var i = 0; i < fields.length; i++) {
                    var f = fields[i];
                    var st = getStatus(f.key, f.val);
                    html += '<tr><td>' + f.label + '</td><td>' + esc(f.display || f.val || '-') + ' <span class="' + st.cls + '">' + st.txt + '</span></td></tr>';
                }
                html += '</table></div>';

                // Plusieurs greffes dans le département : choix explicite
                if (d.rcs_choices && d.rcs_choices.length) {
                    html += '<div class="dirigeants-choice"><strong>🏛️ Greffe du RCS</strong> <small>(plusieurs tribunaux de commerce dans ce département, à vérifier sur l\'<a href="' + esc(d.annuaire_url) + '" target="_blank" rel="noopener">Annuaire des entreprises</a>)</small>';
                    for (var g = 0; g < d.rcs_choices.length; g++) {
                        html += '<label><input type="radio" name="sel_rcs" value="' + esc(d.rcs_choices[g]) + '"' + (g === 0 ? ' checked' : '') + '> ' + esc(d.rcs_choices[g]) + '</label>';
                    }
                    html += '<label><input type="radio" name="sel_rcs" value=""> Aucun RCS</label></div>';
                }

                if (d.is_ei) {
                    html += '<div class="notice notice-info inline" style="margin:15px 0;padding:10px 15px"><strong>Entreprise individuelle</strong><br>• Artisan : immatriculé au RNE, pas de RCS (choisir le profil Artisan, la mention RNE est ajoutée d\'office)<br>• Commerçant : RCS à saisir à la main<br>• Profession libérale : aucun registre</div>';
                }

                if (d.is_association) {
                    html += '<div class="notice notice-info inline" style="margin:15px 0;padding:10px 15px">';
                    html += '<strong>🏛️ Association détectée</strong><br>';
                    html += '• Pas de RCS (non inscrite au registre du commerce)<br>';
                    html += '• TVA généralement non applicable (à remplir manuellement si assujettie)<br>';
                    html += '• Dirigeants à renseigner manuellement (Président, Trésorier, etc.)';
                    html += '</div>';
                    html += '<div class="dirigeants-choice">';
                    html += '<strong>👤 Directeur de la publication :</strong><br>';
                    html += '<label>Nom et fonction : <input type="text" id="import_responsable" value="' + esc(currentValues.client_responsable || '') + '" placeholder="Ex: Jean DUPONT (Président)" style="width:300px"></label>';
                    html += '</div>';
                } else {
                    if (d.dirigeants && d.dirigeants.length > 0) {
                        html += '<div class="dirigeants-choice">';
                        html += '<strong>👤 Choisir le directeur de la publication :</strong>';
                        for (var j = 0; j < d.dirigeants.length; j++) {
                            html += '<label><input type="radio" name="sel_dirigeant" value="' + j + '"' + (j === 0 ? ' checked' : '') + '> ';
                            html += esc(d.dirigeants[j].full_name) + ' (<em>' + esc(d.dirigeants[j].qualite) + '</em>)</label>';
                        }
                        html += '</div>';
                    }
                    if (!d.is_public && !d.is_ei) {
                        html += '<div class="capital-input">';
                        html += '<strong>💰 Capital social</strong> <small>(non disponible via l\'API)</small><br>';
                        html += '<a href="' + esc(d.annuaire_url) + '" target="_blank" rel="noopener">👉 Consulter sur Annuaire Entreprises</a><br><br>';
                        html += '<label>Capital : <input type="text" id="import_capital" value="' + esc(otherEntity ? '' : (currentValues.client_capital || '')) + '" placeholder="Ex: 10 000 €" style="width:180px"></label>';
                        html += '</div>';
                    }
                }

                html += '<div class="import-options">';
                html += '<label><input type="checkbox" id="import_overwrite"> Écraser les données existantes</label>';
                html += '<p class="description">Si décoché, seuls les champs vides seront remplis</p>';
                html += '</div>';
                html += '<div class="siret-actions"><button type="button" id="btn-import" class="button button-primary">📥 Importer les données</button></div>';
                html += '</div>';

                $('#siret-result').html(html).data('entreprise', d);
            });
        });
    });

    $(document).on('click', '#btn-import', function() {
        var d = $('#siret-result').data('entreprise');
        if (!d) return;

        var overwrite = $('#import_overwrite').is(':checked');
        var dirigeant = '';
        var capital = '';

        if (d.is_association) {
            dirigeant = $('#import_responsable').val() || '';
        } else {
            var dirIdx = $('input[name=sel_dirigeant]:checked').val() || 0;
            if (d.dirigeants && d.dirigeants[dirIdx]) {
                dirigeant = d.dirigeants[dirIdx].full_name;
                if (d.dirigeants[dirIdx].qualite) {
                    dirigeant += ' (' + d.dirigeants[dirIdx].qualite + ')';
                }
            }
            capital = $('#import_capital').val() || '';
        }

        var rcs = d.rcs;
        if (d.rcs_choices && d.rcs_choices.length) {
            rcs = $('input[name=sel_rcs]:checked').val() || '';
        }

        function setField(name, value) {
            var $el = $('[name="' + name + '"]');
            if (overwrite || !$el.val()) {
                $el.val(value);
            }
        }

        setField('client_raison_sociale', d.raison_sociale);
        setField('client_address_siege', d.adresse_siege);
        setField('client_siret', d.siret);
        setField('client_siren', d.siren);
        setField('client_tva', d.tva);
        setField('client_rcs', rcs);
        setField('client_responsable', dirigeant);

        // En mode écrasement, le capital est toujours réécrit (vide pour une association)
        if (capital || overwrite) {
            setField('client_capital', capital);
        }

        if (d.profile && (overwrite || !$('#client_profile').val())) {
            $('#client_profile').val(d.profile).trigger('change');
        }

        var $select = $('#client_forme_juridique');
        if (overwrite || !$select.val()) {
            if ($select.find('option[value="' + d.forme_juridique + '"]').length) {
                $select.val(d.forme_juridique).trigger('change');
            } else {
                $select.val('Autre').trigger('change');
                $('[name="client_forme_juridique_autre"]').val(d.forme_juridique);
            }
        }

        var mode = overwrite ? 'remplacées' : 'complétées';
        $('#siret-result').append('<div style="margin-top:20px;padding:15px;background:#d4edda;border:1px solid #28a745;border-radius:4px;color:#155724"><strong>✅ Données ' + mode + ' avec succès !</strong><br>N\'oubliez pas de cliquer sur "Enregistrer" pour sauvegarder.</div>');

        $('html, body').animate({
            scrollTop: $('[name="client_raison_sociale"]').offset().top - 100
        }, 500);
    });

});

// ==================== SCANNER ====================
jQuery(function($) {
    var $btn = $('#ccrgpd-scan-start');
    if (!$btn.length) return;

    function post(action, data) {
        return $.post(ccrgpd.ajax_url, $.extend({ action: action, nonce: ccrgpd.nonce }, data || {}));
    }

    $btn.on('click', function() {
        var $progress = $('.ccrgpd-scan-progress');
        var $log = $('.ccrgpd-scan-log').empty();
        $btn.prop('disabled', true);
        $progress.text('Préparation...');

        post('ccrgpd_scan_start').done(function(r) {
            if (!r.success) { $progress.text('Erreur : ' + r.data); $btn.prop('disabled', false); return; }
            var urls = r.data.urls, i = 0;

            function next() {
                if (i >= urls.length) {
                    $progress.text('Lecture des conteneurs GTM et enregistrement...');
                    post('ccrgpd_scan_finish').done(function(f) {
                        if (!f.success) { $progress.text('Erreur : ' + f.data); $btn.prop('disabled', false); return; }
                        $progress.text('Scan terminé : rechargement...');
                        window.location.hash = '#tab-cookies';
                        window.location.reload();
                    }).fail(function() { $progress.text('Échec de l\'enregistrement.'); $btn.prop('disabled', false); });
                    return;
                }
                $progress.text('Page ' + (i + 1) + ' / ' + urls.length + '...');
                post('ccrgpd_scan_page', { index: i }).done(function(p) {
                    var $li = $('<li>').text(urls[i].replace(/^https?:\/\/[^\/]+/, '') || '/');
                    if (!p.success) {
                        $li.append(' : ').append($('<span class="status-replace">').text(p.data));
                    } else if (p.data.error) {
                        $li.append(' : ').append($('<span class="status-replace">').text(p.data.error));
                    } else {
                        $li.append(' : ').append($('<span>').text(p.data.found.length ? p.data.found.join(', ') : 'rien de repéré'));
                    }
                    $log.append($li);
                }).fail(function() {
                    $log.append($('<li class="status-replace">').text((urls[i] || '') + ' : délai dépassé'));
                }).always(function() { i++; next(); });
            }
            next();
        }).fail(function() { $progress.text('Échec du lancement.'); $btn.prop('disabled', false); });
    });
});
