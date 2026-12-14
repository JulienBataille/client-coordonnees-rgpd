# Coordonnées & RGPD

Plugin WordPress qui centralise les coordonnées d'un site, génère ses pages légales (LCEN, RGPD, Code de la consommation, accessibilité) et contrôle leur cohérence avec ce que le site fait réellement.

Développé pour industrialiser la production de sites vitrines : les coordonnées sont saisies une seule fois dans un écran d'administration, puis diffusées partout via des shortcodes. Un changement de numéro de téléphone se répercute sur l'ensemble du site sans toucher au contenu.

**Version courante :** 6.0.4 · **WordPress :** 5.3+ (ability MCP : 6.9+), testé sur 7.2 · **PHP :** 7.4+

---

## Ce que fait le plugin

**Centralisation des coordonnées**
Téléphones (deux), email, adresses, horaires d'ouverture, fiche Google, forme juridique, SIRET, TVA, RCS, directeur de publication, hébergeur. Saisi une fois, réutilisé partout. Les liens `tel:` sont normalisés quelle que soit la saisie (`05 58...`, `+33 5 58...`, `0033...`, `+33 (0)5...`).

**Profil de structure**
Société commerciale, artisan, profession libérale ou réglementée, association, collectivité, plus une case « vend à des particuliers ». Le profil décide des mentions publiées (immatriculation au RNE pour un artisan, capital, RNA, DPO, médiation) et des contrôles.

**Génération des pages légales**
Mentions légales, politique de confidentialité et déclaration d'accessibilité produites à partir des données saisies. Sections conditionnelles : profession réglementée, médiation de la consommation, réalisation et hébergement séparés quand l'hébergeur n'est pas l'agence, crédits, DPO, transferts hors Union européenne. Date « Dernière mise à jour » tenue automatiquement.

**Coordonnées de l'agence centralisées**
Les coordonnées MATRYS et l'identité de l'hébergeur « Infrastructure MATRYS » sont lues dans les constantes du plugin : une correction se propage à tout le parc par la mise à jour. La base ne garde qu'une surcharge propre au site.

**Hébergement MATRYS vérifié par le DNS**
En mode « Infrastructure MATRYS », le plugin contrôle chaque jour l'enregistrement A du domaine du site. Tant qu'il pointe sur l'IP de Matrys-Tech (`217.182.252.137`, modifiable par le filtre `ccrgpd_matrys_ips`), MATRYS est publié comme hébergeur. S'il pointe ailleurs, les mentions légales affichent « Hébergeur à renseigner » et l'onglet Conformité lève une erreur jusqu'à ce que l'hébergeur réel soit choisi : un site parti chez un autre hébergeur n'annonce plus MATRYS à tort. Un échec de résolution, une IP privée, le proxy Cloudflare ou un site local donnent « indéterminé » et ne changent rien ; un départ n'est retenu qu'après deux contrôles concordants à une heure d'intervalle, ou un clic sur « Vérifier maintenant ». Le DNS n'est jamais interrogé pendant l'affichage d'une page. Le plugin reste entièrement fonctionnel hors de l'infrastructure MATRYS.

**Recherche SIRET automatique**
Saisie du SIRET dans l'administration, le plugin interroge l'API publique `recherche-entreprises.api.gouv.fr` et pré-remplit la raison sociale, l'adresse, la forme juridique, le SIREN et le profil. Le numéro de TVA intracommunautaire est calculé à partir du SIREN. Le greffe du RCS n'est déduit que dans les départements qui n'en comptent qu'un (choix explicite dans les Landes, les Pyrénées-Atlantiques, la Gironde...), et aucun RCS n'est proposé pour une entreprise individuelle.

**Analyse des formulaires**
Le plugin lit les formulaires Forminator et SureForms, classe chaque champ par catégorie de données personnelles et **propose** le texte « Données collectées » de la politique, avec finalité, base légale (dont mesures précontractuelles et mission d'intérêt public), durée de conservation (dont durée libre), destinataires et sous-traitants. Le texte proposé n'est publié qu'une fois validé (« Valider maintenant » dans l'onglet RGPD) ; il est alors figé avec l'empreinte des champs. Un formulaire non validé publie une phrase générique (« Les informations que vous saisissez dans ce formulaire. ») ; un champ ajouté, retiré ou renommé après validation est signalé sans que le texte publié change. Un texte saisi à la main est publié tel quel et vaut validation. Les formulaires dont la base « consentement » n'a pas de case de consentement sont signalés.

**Mention sous formulaire**
`[rgpd_form id="forminator_12"]`, ou injection automatique sous le formulaire, génère la mention d'information (première couche) depuis la même configuration que la politique : plus de texte tapé à la main qui contredit la politique.

**Traitements hors formulaire**
Newsletter inscrite par un formulaire Brevo, réservation ou prise de rendez-vous sur un outil externe, messagerie de la fiche Google : saisis dans l'onglet RGPD (modèles prêts à l'emploi), publiés dans le tableau des traitements.

**Sous-traitants et transferts**
Registre des sous-traitants pré-rempli avec la stack (hébergeur, Brevo, OVH, Cloudflare, Google, Meta...), détection (clé Brevo, relais SMTP dont Post SMTP, Turnstile, paiements), sélection par formulaire. La détection coche une proposition et alerte ; rien n'est publié tant que la liste n'a pas été enregistrée. Les éditeurs des traceurs publiés (Google, Meta, Microsoft...) sont listés d'office : ils suivent l'inventaire WPConsent, sans case à cocher. La politique publie « Destinataires et sous-traitants » et « Transferts hors de l'Union européenne » avec leurs garanties.

**Durées de conservation alignées sur Forminator**
« Selon Forminator » affiche la durée réellement appliquée (réglage global ou propre au formulaire), avec l'anonymisation de l'adresse IP. Les incohérences sont signalées. Lecture seule : le plugin n'écrit jamais dans les réglages de Forminator.

**Cookies et traceurs : WPConsent, source unique**
Ce qui est publié et ce qui est détecté sont deux choses distinctes.
- Publié : l'inventaire de WPConsent (ses services et cookies, ce que la bannière gère). La section Cookies, le Consent Mode et les sous-traitants des traceurs en découlent. Sans WPConsent : la liste déclarée dans l'onglet Cookies & traceurs. Règle MATRYS : un traceur, c'est WPConsent.
- Détecté : extensions actives (GTM4WP, PixelYourSite, Site Kit, MonsterInsights, ExactMetrics, Matomo, Meta Pixel, attribution WooCommerce) et clé reCAPTCHA de Forminator. La détection ne publie rien : elle produit des écarts.
- Écarts : « détecté, absent de WPConsent » en erreur, avec un bouton « Ajouter à WPConsent ». Le plugin n'écrit jamais dans WPConsent sans ce clic, et n'en retire jamais rien.

Selon la situation, la section Cookies publie : l'inventaire WPConsent avec le mode de consentement Google et le bouton de retrait ; la phrase « aucun traceur » quand la situation a été vérifiée (réglage « Vérification » de l'onglet Cookies & traceurs) ; Matomo exempté seul avec son module d'opposition ; la liste déclarée sans gestionnaire de consentement (erreur bloquante) ; un texte prudent tant que la situation n'est ni vérifiée, ni déclarée, ni gérée par WPConsent (avertissement, jamais « aucun traceur »).

Le contrôle des contenus intégrés, des polices Google, des émojis, de Gravatar, des conteneurs GTM et des domaines tiers relève de la recette (vrai navigateur), plus du plugin.

**Versions des pages légales**
La date « Dernière mise à jour » suit le texte réellement publié : une empreinte du rendu (balises et ordre ignorés) est comparée après chaque modification de réglage, chaque changement dans WPConsent et une fois par jour. Quand le texte change, la version est archivée (30 par page, consultables dans l'onglet Outils), la date avance et la page est purgée du cache (W3 Total Cache, WP Rocket). Preuve de ce qui était en ligne à une date donnée.

**Cloudflare Turnstile**
Quand un formulaire Forminator utilise Turnstile, la politique ajoute un paragraphe « Protection contre les robots ».

**Accessibilité**
État de conformité, audit, taux, non-conformités, dérogations, contact, schéma pluriannuel. `[mention_accessibilite]` pour le pied de page, `[declaration_accessibilite]` pour la page. Voies de recours vers le Défenseur des droits pour une collectivité.

**Données structurées via SEOPress**
L'onglet SEO écrit dans le Knowledge Graph de SEOPress (9.8 minimum) au lieu de produire un JSON-LD concurrent. Identité synchronisée depuis les onglets Coordonnées et Juridique, fiche Google ajoutée aux profils liés (sameAs). Les horaires sont exposés au thème par `ccrgpd_opening_hours_schema()`.

**Contrôles de conformité**
Onglet « Conformité » (erreurs, avertissements, informations, compteur dans le menu) : pages légales absentes ou non déclarées, identité incomplète, médiateur manquant pour une clientèle de particuliers, DPO manquant pour une collectivité, accessibilité, traceurs sans consentement, situation des cookies non vérifiée, formulaires non validés ou modifiés depuis leur validation, durées incohérentes, sous-traitants détectés non déclarés, Knowledge Graph.

**Audit du parc par MCP**
Ability `ccrgpd/status` (Abilities API, exposée par le MCP Adapter, administrateurs) et route `GET /wp-json/ccrgpd/v1/status` : tout l'état de conformité du site en JSON, état de validation de chaque formulaire et rapport du passage en 6.0 compris. Les options `refresh` et `scan` sont acceptées pour compatibilité, sans effet.

**Outils**
Création des pages légales manquantes (brouillon de confidentialité WordPress réutilisé, page déclarée dans Réglages > Confidentialité), export et import JSON des réglages (complet, ou gabarit sans les coordonnées ni les formulaires).

**Multilingue et multi-pays**
Jeux de textes légaux en français et en anglais. Indicatifs téléphoniques gérés pour la France, la Belgique, la Suisse, le Luxembourg, l'Allemagne, l'Espagne, l'Italie et le Royaume-Uni.

**Mise à jour automatique depuis GitHub**
Le plugin se met à jour depuis ce dépôt, directement dans l'écran des extensions de WordPress. Détail d'implémentation dans la section dédiée plus bas.

---

## Shortcodes

### Coordonnées

| Shortcode | Rendu |
|---|---|
| `[client_email]` | Email cliquable, encodé contre la collecte. Options : `label`, `link="0"`, `class` |
| `[client_tel]` | Téléphone cliquable, lien normalisé. Options : `n="2"`, `label`, `link="0"`, `class` |
| `[client_address]` | Adresse de l'établissement. Option : `inline="1"` |
| `[client_address_siege]` | Adresse du siège social. Option : `inline="1"` |
| `[client_horaires]` | Horaires groupés. Options : `format` (`list`, `inline` ou `table`), `class` |
| `[client_avis_google]` | Lien vers le formulaire d'avis de la fiche Google |
| `[client_itineraire]` | Lien d'itinéraire Google Maps (sans traceur sur le site) |
| `[client_fiche_google]` | Lien vers la fiche Google |
| `[client_reseaux]` | Réseaux sociaux de l'onglet SEO. Options : `icons="1"`, `class` |
| `[site_title]` | Nom du site |
| `[site_link]` | Lien vers l'accueil |

### Pages légales

| Shortcode | Rendu |
|---|---|
| `[mentions_legales titre="0"]` | Mentions légales (`titre="0"` : sans H1, le thème affiche le titre de la page) |
| `[politique_confidentialite titre="0"]` | Politique de confidentialité |
| `[declaration_accessibilite titre="0"]` | Déclaration d'accessibilité |

### Composants

| Shortcode | Rendu |
|---|---|
| `[rgpd_form id="forminator_12"]` | Mention d'information sous un formulaire |
| `[rgpd_mentions]` | Tableau des traitements de données |
| `[rgpd_droits]` | Rappel des droits, DPO compris |
| `[rgpd_cookies]` | Liste WPConsent, services déclarés ou phrase « aucun traceur » |
| `[client_mediateur]` | Médiateur de la consommation (CGV) |
| `[mention_accessibilite]` | « Accessibilité : partiellement conforme », lien vers la déclaration |
| `[matrys_block]` | Bloc de crédit de l'agence |

### Pour le thème

- `ccrgpd_opening_hours_schema()` : `openingHoursSpecification` pour le JSON-LD du thème (même nœud que le Knowledge Graph).
- Filtres : `ccrgpd_has_trackers`, `ccrgpd_detected_trackers`, `ccrgpd_published_trackers` (`ccrgpd_effective_trackers` conservé), `ccrgpd_detected_processors`, `ccrgpd_checks`, `ccrgpd_opening_hours_schema`.

---

## Écran d'administration

Un menu unique, dix onglets :

- **Conformité** : état du site, liens vers l'onglet à corriger
- **Coordonnées** : téléphones, email, adresse, horaires, fiche Google
- **Juridique** : profil, recherche SIRET, identité légale, médiation, DPO, profession réglementée, crédits
- **Agence & hébergeur** : surcharge éventuelle des coordonnées MATRYS, hébergeur
- **Cookies & traceurs** : inventaire WPConsent et écarts (ajout à WPConsent), détection, déclaration sans WPConsent, Matomo, Consent Mode, vérification
- **Accessibilité** : déclaration et mention
- **RGPD** : sous-traitants, formulaires (validation du texte publié), traitements hors formulaire
- **SEO** : Knowledge Graph de SEOPress
- **Outils** : pages légales, versions archivées, export et import
- **Shortcodes** : liste de référence à copier

Coordonnées, Juridique, Agence & hébergeur, Cookies & traceurs et Accessibilité partagent un formulaire ; RGPD, SEO et Outils ont le leur. Après un enregistrement, l'écran revient sur l'onglet d'origine.

---

## Réglages et MCP

Les réglages sont des options `client_*`, `matrys_*` et `ccrgpd_*` (liste blanche du bridge MATRYS) plus `rgpd_settings`. Le nettoyage est branché sur `sanitize_option_{option}` dès l'initialisation : il s'applique aussi aux écritures par MCP, REST ou import. Une écriture partielle de `rgpd_settings` sans `processors` ou `manual` conserve les valeurs existantes.

---

## Mise à jour depuis GitHub

Le plugin s'accroche à `pre_set_site_transient_update_plugins` et `plugins_api` pour apparaître dans les mises à jour natives de WordPress.

Il ne consulte pas l'API GitHub. Il envoie une requête HEAD sur `/releases/latest` et lit le tag dans l'en-tête `Location` de la redirection 302. Deux avantages : aucun quota d'API à respecter, et aucun jeton d'authentification à distribuer sur les sites installés. Le tag est lu tel quel dans l'en-tête et jamais reconstruit, pour rester compatible avec des conventions de nommage variables.

Le résultat est mis en cache dans un transient, avec une durée de vie plus courte en cas d'échec afin de retenter rapidement sans marteler le serveur.

Le paquet téléchargé est l'archive du tag. Comme GitHub y ajoute un dossier racine du type `nom-du-depot-4.1.6`, un filtre `upgrader_source_selection` renomme ce dossier avant l'installation, faute de quoi WordPress installerait une seconde extension au lieu de mettre à jour l'existante.

**Publier une mise à jour** revient donc à créer une release taguée sur ce dépôt, après avoir incrémenté la version dans l'en-tête du plugin et la constante `CCRGPD_VERSION`.

---

## Tests

Banc sans serveur de base de données : WordPress fr_FR sur SQLite, WP-CLI, Forminator et WPConsent, téléchargés une fois dans `<dossier>/cache`.

```
tests/migration.sh <dossier> [tag]   Six profils de sites types installés sur la dernière 5.x (ou le tag donné),
                                     changements voulus listés dans tests/expected-changes/<tag>.txt,
                                     puis mise à jour vers la copie de travail : aucun écart de rendu public admis,
                                     aucune erreur PHP, contrôle par empreinte des pages légales.
tests/suite.sh <dossier>             Tests fonctionnels sur un site neuf (validation des formulaires, cookies,
                                     sous-traitants, hébergeur, écran d'administration).
```

Les deux tournent dans GitHub Actions à chaque push (`.github/workflows/tests.yml`), la migration depuis la dernière 5.x et depuis la dernière version stable, avec la vérification de syntaxe en PHP 7.4 et 8.3.

**Procédure de publication** : une version qui change la logique de publication sort d'abord en préversion GitHub (`--prerelease`), que le parc ne reçoit pas (`/releases/latest` l'ignore). Elle est contrôlée sur deux ou trois préprods, puis promue en version stable.

---

## Installation

1. Télécharger l'archive de la [dernière release](https://github.com/JulienBataille/client-coordonnees-rgpd/releases/latest)
2. Extensions → Ajouter → Téléverser une extension
3. Activer
4. Ouvrir le menu **Coordonnées & RGPD**, renseigner les onglets Coordonnées et Juridique
5. Onglet **Outils** : « Créer les pages manquantes »
6. Traiter les points de l'onglet **Conformité**

Les mises à jour suivantes remontent automatiquement dans WordPress.

Note : l'archive téléchargée directement depuis le bouton « Code » de GitHub contient un dossier racine suffixé par le nom de la branche. Il faut le renommer avant l'installation manuelle, ou passer par une release.

---

## Structure

```
client_coordonnees.php          Amorce : constantes, chargement, hooks d'activation
includes/
  constants.php                 Profils, greffes, hébergeurs, jeux de textes légaux FR et EN
  class-settings.php            Registre des réglages et nettoyage (hors admin compris)
  class-plugin.php              Initialisation, migrations du schéma, purge du cache
  class-admin.php               Écran d'administration, Settings API, endpoints AJAX
  class-shortcodes.php          Rendu des shortcodes et des pages légales
  class-phone.php               Normalisation des numéros (E.164, liens tel:)
  class-hours.php               Horaires : stockage, rendu groupé, schema.org
  class-trackers.php            Liste publiée, détection par extensions, écarts, situation de la section Cookies
  class-migration.php           Passage en 6.0 : reprise de ce que la 5.x publiait en réglages validés
  class-wpconsent.php           Inventaire WPConsent, ajout manuel d'un service
  class-versions.php            Versions des pages légales : empreinte, archive, date de mise à jour
  class-hosting.php             Hébergement Matrys-Tech vérifié par l'enregistrement A du domaine
  class-processors.php          Registre des sous-traitants, transferts hors UE
  class-form-analyzer.php       Lecture Forminator/SureForms, classification des champs, suggestions
  class-form-notice.php         Mention d'information sous formulaire
  class-forminator-privacy.php  Durées de conservation et Turnstile dans Forminator
  class-retention.php           Durée affichée dans la politique et contrôle de cohérence
  class-seopress.php            Onglet SEO : écriture dans le Knowledge Graph de SEOPress
  class-api-entreprises.php     API Recherche d'entreprises, calculs TVA et RCS
  class-checks.php              Contrôles de conformité
  class-tools.php               Pages légales, export et import
  class-abilities.php           Ability ccrgpd/status et route REST
  class-matrys-github-updater.php   Mise à jour depuis les releases GitHub
assets/                         CSS et JS de l'administration
tests/                          Banc WordPress SQLite, test de migration, tests fonctionnels
```

---

## Dépendances

Aucune dépendance obligatoire. L'onglet RGPD ne devient utile qu'en présence de [Forminator](https://wordpress.org/plugins/forminator/) ou de [SureForms](https://wordpress.org/plugins/sureforms/). L'onglet SEO demande [SEOPress](https://wordpress.org/plugins/wp-seopress/) 9.8 ou plus. La section Cookies s'appuie sur WPConsent quand il est actif (testé avec WPConsent Premium 1.2.2) ; le bouton « Ajouter à WPConsent » passe par sa bibliothèque en ligne. L'ability MCP demande WordPress 6.9 (Abilities API) et le MCP Adapter ; la route REST fonctionne sans.

La recherche SIRET utilise l'API publique [Recherche d'entreprises](https://recherche-entreprises.api.gouv.fr), qui ne demande pas de clé.

---

## Avertissement

Ce plugin produit des textes légaux à partir des informations saisies et validées. Il facilite la mise en conformité, il ne la garantit pas. Les textes générés doivent être relus et adaptés à la situation réelle de chaque structure.

---

## Licence

GPL v2 ou ultérieure, comme WordPress.

---

## Historique

**6.0.4**
- Correctif : le verrou du contrôle des versions passait par `add_option()`, dont l'INSERT ... ON DUPLICATE KEY UPDATE répond « vrai » à une seconde requête : deux contrôles pouvaient tourner ensemble (la relecture de l'empreinte en base évitait déjà le doublon). Verrou par INSERT IGNORE direct, reprise d'un verrou périmé (plus de 60 s) par une seule requête.
- Correctif : un contrôle refusé parce qu'un autre tournait était perdu ; un changement de réglage tombé à ce moment n'était archivé, et sa date n'avançait, qu'au contrôle quotidien. Il est replanifié une minute plus tard.
- Tests : écarts de texte admis déclarés par version de référence (`tests/expected-changes/<tag>.txt`). Aucun texte publié ne change.

**6.0.3**
- Correctif (texte proposé) : une commune ou une ville seule devenait « adresse postale », ce qui annonçait une adresse complète non collectée. « Adresse postale » n'est plus proposé que si une rue ou une adresse est demandée ; sinon le libellé est repris tel quel. Les sigles restent en capitales (CV, SIRET, TVA...).
- Correctif : deux requêtes simultanées pouvaient archiver deux fois la même version d'une page légale. Verrou pendant le contrôle et relecture en base de la dernière empreinte archivée avant d'archiver.

**6.0.2**
- Nouveau : les mentions légales rappellent que le médiateur de la consommation doit être saisi dans l'année qui suit la réclamation écrite (article L.612-2 du Code de la consommation), en français et en anglais. Les sites qui affichent un médiateur auront une nouvelle version archivée.
- Analyse des champs : « CV » (ou « curriculum ») classé en données professionnelles, « commune » reconnue comme adresse. Seul le texte proposé change : le texte des formulaires déjà validés reste figé.
- Tests : écarts de texte voulus déclarés par version (`tests/expected-changes.txt`), test de mise à jour depuis la dernière version stable.

**6.0.1**
- Correctif : alerte « Le passage en 6.0 a modifié le texte publié » levée à tort quand la dernière version archivée datait d'avant la 5.1.3 (5.1.3 installée sans archivage, faute de modification de réglage ou de passage du cron quotidien). Les corrections de la 5.1.3 étaient prises pour un écart de la migration. L'alerte devient un avertissement qui donne la date de la version comparée et la piste 5.1.3, renvoie vers l'historique et se retire par « J'ai relu, retirer l'alerte » (la trace reste dans le rapport `ccrgpd/status`).
- Nouveau : le texte des pages légales est archivé à chaque changement de version du plugin, avec la version qui l'a produit. Une prochaine migration comparera au dernier texte réellement en ligne.

**6.0.0**
Principe : ce qui est publié vient de réglages validés par une personne ; la détection ne fait plus que proposer et alerter.
- Formulaires : le texte « Données collectées » proposé par l'analyse des champs n'est publié qu'une fois validé, puis figé avec l'empreinte des champs. Formulaire non validé : phrase générique. Champs modifiés après validation : avertissement, le texte validé reste publié. Choix « Validation » et aperçu du texte publié pour chaque formulaire.
- Cookies : la phrase « aucun traceur » n'est publiée que si la situation est vérifiée. Situation non vérifiée sans traceur détecté : avertissement au lieu d'erreur.
- Sous-traitants : la détection ne publie plus rien tant que la liste n'a pas été enregistrée (elle coche une proposition).
- WPConsent : plus aucune écriture automatique (ajout des balises GTM après scan, pages ajoutées à son scan). Le bouton « Ajouter à WPConsent » reste.
- Retiré : scanner local (pages servies, conteneurs GTM, scan hebdomadaire), recherche des traceurs dans les contenus et réglages, détection des pages qui intègrent chaque formulaire. Ces contrôles relèvent de la recette.
- Passage en 6.0 : ce que la 5.x publiait est enregistré en réglages validés (origine « migration »), pour qu'aucune page publique ne change. Rapport dans l'ability `ccrgpd/status` ; erreur dans l'onglet Conformité si une page légale a changé malgré tout. Installation neuve : rien n'est validé d'office.
- Tests : banc WordPress SQLite, test de migration sur six profils de sites, tests fonctionnels, GitHub Actions.

**5.1.3**
- Correctif : l'analyse des champs cherchait ses mots-clés n'importe où dans le libellé. « Nombre et type de bagages » était classé en date de naissance (« age » dans « bagages »), et le même piège guettait « hôtel » (« tel »), « programme » (« mme »), « agence » (« age »). Mots entiers désormais (pluriel admis), début de mot pour les champs ignorés.
- Correctif : les champs sans catégorie (dates, nombre de personnes, formule, choix...) disparaissaient de la politique. Ils sont publiés sous « Informations sur votre demande », avec les champs de contenu libre (message, objet, précisions) ; l'alerte de relecture ne s'affiche plus quand « Données collectées » est saisi à la main. « Nom » ou « Votre nom » seul est classé en identité.
- Correctif : finalité vide publiée « - ». Finalité par défaut « Répondre à votre demande », signalée dans l'onglet Conformité pour être précisée ; traitement hors formulaire sans finalité en erreur.
- Correctif : rôle de Google figé (« mesure d'audience, cartes, vidéos ») et phrase du mode de consentement figée (« mesure d'audience, publicité »). Les deux nomment désormais les services Google réellement publiés et leur finalité (GA4 seul : « Google Analytics (mesure d'audience) »).
- Correctif : Brevo annoncé pour « l'envoi des e-mails du site et des campagnes » quand il ne sert que de relais SMTP ; rôle « Envoi des e-mails du site » dans ce cas.
- Correctif : carte Google Maps intégrée en `www.google.com/maps?...&output=embed` non reconnue, et façade à chargement différé (carte chargée au clic, `data-src` sur un `div` ou un bouton) ignorée par le scanner.
- Nouveau : libellé « Directeur » ou « Directrice de la publication » au choix (onglet Juridique).
- Nouveau : précisions de la médiation à cocher, délai de 60 jours avant saisine et exclusion des prestations sous prescription médicale (établissements thermaux, soins), publiées dans les mentions légales et dans `[client_mediateur]`.

**5.1.2**
- Correctif : un simple lien vers Google Maps (fiche Google `maps.google.com/?cid=`, lien de localisation dans un réglage Astra, un widget ou un contenu) était pris pour une carte intégrée, d'où une fausse erreur « Google Maps détecté mais absent de WPConsent ». Seules les intégrations comptent : iframe `/maps/embed`, ancien format `?output=embed` (bloc carte Spectra), API JavaScript Maps, bloc `uagb/google-map`.
- Correctif : dans les scripts en ligne, le scanner ne compte plus comme intégration un lien vers un profil ou une fiche (YouTube, Google Maps, Calendly, Facebook, Instagram) ; seules les adresses d'intégration ou de chargeur comptent.

**5.1.1**
- Correctif : hébergeur inconnu publié « Hébergeur à renseigner. : Hébergement du site et des données (Union européenne) » dans les sous-traitants ; plus de pays affirmé, plus de place dans les transferts hors UE, ni de point parasite dans les tableaux des formulaires.
- Correctif : un second contrôle indéterminé laissait le changement en attente jusqu'au contrôle du lendemain ; la confirmation est retentée toutes les heures.
- Nouveau : filtre `pre_ccrgpd_host_lookup` (court-circuit de la résolution DNS, pour les tests) ; libellé « Infrastructure MATRYS (vérifiée par le DNS) » raccourci.

**5.1.0**
- Nouveau : en mode « Infrastructure MATRYS », l'hébergeur est vérifié chaque jour par l'enregistrement A du domaine. Domaine qui ne pointe plus sur Matrys-Tech : « Hébergeur à renseigner » dans les mentions légales et le registre des sous-traitants, erreur dans l'onglet Conformité, au lieu d'annoncer MATRYS à tort. Résultat indéterminé (DNS en échec, IP privée, Cloudflare, site local) sans effet ; changement retenu après deux contrôles concordants ou un contrôle manuel.
- Nouveau : alerte quand le domaine pointe sur Matrys-Tech alors qu'un autre hébergeur est déclaré.
- Nouveau : bouton « Vérifier maintenant » dans l'onglet Agence & hébergeur ; état de la détection dans l'ability `ccrgpd/status` (clé `hosting`) ; filtre `ccrgpd_matrys_ips`.

**5.0.0**
- Correctif : `[client_tel]` produisait un lien faux pour un numéro saisi au format international (`+33 5 58...` donnait `tel:+3333558...`, idem pour `0033...` et `+33 (0)5...`). Normalisation unique pour les liens et le Knowledge Graph, 0 initial conservé pour l'Italie, numéros courts (1007) gérés.
- Correctif : le greffe du RCS était déduit du seul département, faux à Mont-de-Marsan, Bayonne, Libourne, Bergerac, Saintes, Toulon, Aix-en-Provence, Cannes... Choix explicite à l'import dans les départements à plusieurs greffes. Plus de RCS calculé pour une entreprise individuelle (artisan au RNE, libéral sans registre).
- Correctif : les coordonnées de l'agence étaient écrites en base à l'activation, donc jamais mises à jour par une nouvelle version. Elles sont lues dans les constantes ; la migration supprime les copies identiques.
- Correctif : sans WPConsent, la politique affirmait « aucun traceur » même avec GTM4WP, PixelYourSite, Matomo ou une vidéo intégrée. Elle ne le dit plus dès qu'un traceur est détecté.
- Nouveau : WPConsent source unique de la liste publiée ; détection réduite aux écarts ; ajout à WPConsent des balises que son scanner ne voit pas derrière GTM (automatique selon son réglage « Auto-Update Services », sinon bouton), jamais de suppression ; pages à formulaire, pages légales et pages à contenu intégré ajoutées à son scan.
- Nouveau : versions archivées des pages légales, date « Dernière mise à jour » par page qui ne bouge que si le texte change.
- Correctif : la politique n'offrait aucun moyen de retirer son consentement (textes présents mais jamais affichés). Lien d'ouverture du panneau WPConsent.
- Correctif : le lien vers la politique disparaissait des mentions légales quand la page n'était pas déclarée dans Réglages > Confidentialité ; repli sur la page qui porte le shortcode, et alerte.
- Correctif : transient du contrôle de mise à jour mal nommé à l'activation (purge sans effet).
- Correctif : données de l'API Recherche d'entreprises échappées dans l'aperçu d'import SIRET.
- Correctif : bases légales et durées en français dans la politique anglaise.
- Nouveau : profil de structure et clientèle de particuliers ; médiateur de la consommation ; hébergeur distinct de la réalisation ; DPO ; profession réglementée ; RNA ; crédits ; immatriculation RNE pour un artisan.
- Nouveau : déclaration d'accessibilité et mention de pied de page.
- Nouveau : détection et déclaration des traceurs, Matomo exempté avec opposition, Consent Mode basique ou avancé, case « Vérifié ».
- Nouveau : scanner local des pages servies et des conteneurs GTM publiés (lecture des balises, pas de recherche de chaînes : le moteur de GTM contient des adresses Google Ads même sans balise Ads), reprise du scan WPConsent, scan hebdomadaire, alertes polices Google, reCAPTCHA, émojis, Gravatar, domaines tiers inconnus.
- Nouveau : registre des sous-traitants, sélection par formulaire, sections « Destinataires et sous-traitants » et « Transferts hors de l'Union européenne ».
- Nouveau : bases légales « mesures précontractuelles » et « mission d'intérêt public », suggestions revues (devis et candidature en précontractuel, contact en intérêt légitime, collectivité en intérêt public) ; alerte « consentement » sans case de consentement ; durée de conservation libre.
- Nouveau : traitements hors formulaire avec modèles (newsletter Brevo, réservation, rendez-vous, messagerie Google).
- Nouveau : mention d'information sous formulaire (`[rgpd_form]` ou injection automatique) ; détection des formulaires intégrés nulle part.
- Nouveau : second téléphone, horaires structurés (`[client_horaires]`, `ccrgpd_opening_hours_schema()`), fiche Google (avis, itinéraire, sameAs), `[client_reseaux]`, options des shortcodes de coordonnées, e-mail encodé.
- Nouveau : onglet Conformité, compteur dans le menu, ability MCP `ccrgpd/status` et route REST ; création des pages légales ; export et import JSON ; date de dernière mise à jour des pages légales ; retour sur l'onglet d'origine après enregistrement.
- Nettoyage des réglages branché hors écran d'administration (MCP, REST, import) ; tableaux des traitements avec légende et en-têtes de ligne (accessibilité).


**4.3.2**
- Correctif : sans WPConsent, la politique affichait une liste de cookies inventée (Google Analytics, cookies WordPress) et renvoyait vers un gestionnaire de consentement absent. La section Cookies dit maintenant qu'aucun traceur n'est utilisé, avec une variante quand Turnstile protège un formulaire. Filtre `ccrgpd_has_trackers` pour forcer l'ancien comportement.
- Correctif : sans WPConsent, la phrase sur les mesures d'audience des « Données collectées » est remplacée par celle des journaux techniques du serveur.
- Correctif : un champ e-mail libellé « Adresse professionnelle » était annoncé comme « adresse postale ». Le type du champ (e-mail, téléphone, nom, adresse) prime désormais sur le libellé, y compris pour SureForms.
- Correctif : un champ « Pays » ou « Département ou pays » seul n'est plus annoncé comme « adresse postale ».
- Correctif : une adresse saisie avec des fins de ligne Windows s'affichait « Victor Hugo , 75016 » dans « Exercer vos droits ».
- Onglet RGPD : champ « Données collectées » par formulaire, pour remplacer le texte détecté quand l'analyse se trompe ou oublie un champ (vide : détection automatique, affichée en grisé).
- Accessibilité : liens des pages légales soulignés (style en ligne chargé seulement sur les pages qui affichent une page légale), pour ne pas les distinguer par la seule couleur.

**4.3.1**
- Réglages de l'onglet RGPD (`rgpd_settings`) lisibles et modifiables par MCP via l'ability `matrys/option` du bridge MATRYS (filtre `matrys_bridge_option_whitelist`), avec le même nettoyage que l'écran de réglages.

**4.3.0**
- Correctif : les durées suggérées n'existaient pas dans la liste des durées. Un formulaire jamais configuré affichait « - » dans la politique, et le premier enregistrement de l'onglet RGPD enregistrait « 6 mois » sans que personne l'ait choisi. Les sites déjà configurés gardent leur valeur : l'onglet RGPD signale désormais l'écart avec Forminator.
- Correctif : la section « Traitements » n'apparaissait pas dans la politique tant que l'onglet RGPD n'avait jamais été enregistré.
- Correctif : un champ « Adresse e-mail » était annoncé comme « adresse postale » dans les données collectées.
- Correctif : un formulaire « Désinscription » recevait la finalité d'un formulaire d'inscription.
- Durées de conservation « Selon Forminator », alertes de cohérence, anonymisation de l'IP.
- Paragraphe Cloudflare Turnstile dans la politique.
- Onglet SEO : écriture dans le Knowledge Graph de SEOPress, synchronisation automatique de l'identité.
- Plus de tiret cadratin dans les textes générés.
- Purge du cache de page (W3 Total Cache, WP Rocket) quand une coordonnée, une donnée juridique ou la configuration RGPD change : elles sont affichées sur toutes les pages.
- Import SIRET : forme juridique, code NAF et état affichés avant l'import ; si le SIREN change, un avertissement demande de vérifier le responsable de publication (conservé pour une association, à choisir parmi les dirigeants pour une société), le capital précédent n'est pas repris et il est vidé en mode écrasement.
- Onglet SEO : icône carrée du site proposée comme logo (icône WordPress ou Favicon by RealFaviconGenerator), alerte sous 112 x 112 px, alertes de cohérence avec l'onglet Juridique (type NGO pour une société, TVA renseignée pour une association).
