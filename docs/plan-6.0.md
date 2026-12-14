# Coordonnées & RGPD 6.0 : plan de simplification

Statut : validé le 14/12/2026 (décisions en section 7). Base : 5.1.3.

## 1. Constat

- 6 versions en 6 jours (4.3.2 à 5.1.3), dont une refonte de 6 300 lignes. Chaque version part sur tout le parc par la mise à jour automatique, sans préprod.
- Les correctifs récents viennent presque tous de la partie qui devine : « age » trouvé dans « bagages », lien Google Maps pris pour une carte intégrée, carte en `?output=embed` non reconnue, liste de cookies inventée, hébergeur inconnu annoncé « dans l'UE ».
- Cette partie ne peut pas converger : deviner du contenu juridique à partir du HTML et des libellés révèle un nouveau cas à chaque nouveau site.
- Le vrai problème : une devinette écrit directement dans les pages publiques. Un faux positif devient une phrase juridique fausse chez un client, donc une version en urgence, donc une rustine de plus.

## 2. Principe de la 6.0

**Ce qui est publié vient de réglages validés par une personne. La détection propose et alerte, elle n'écrit jamais dans une page publique.**

Règle de tri pour chaque fonction :

| Type | Exemple | Statut en 6.0 |
|---|---|---|
| Lit une saisie | coordonnées, SIRET, médiateur | Garder |
| Lit le réglage d'un autre outil | durée de conservation Forminator, inventaire WPConsent, Turnstile activé sur un formulaire | Garder |
| Contrôle borné et prudent | enregistrement A du domaine (hébergeur), complétude des mentions | Garder |
| Devine à partir de texte ou de HTML | type de donnée d'après le libellé, traceurs d'après le HTML servi, conteneurs GTM | Suggestion ou alerte seulement, ou sortie du plugin |

La 5.0 applique déjà ce principe aux cookies avec WPConsent : WPConsent fournit la liste publiée, la détection ne signale que des écarts. La 6.0 l'étend à tout le plugin.

## 3. Inventaire

### Garder tel quel

- Coordonnées, horaires, fiche Google, réseaux, shortcodes de coordonnées (`class-shortcodes`, `class-phone`, `class-hours`).
- Import SIRET, TVA, RCS et greffes (`class-api-entreprises`, `constants`).
- Pages légales générées depuis les réglages, versions archivées et date de mise à jour (`class-versions`).
- Durées Forminator et Turnstile (`class-forminator-privacy`, `class-retention`) : lecture de réglages.
- Hébergeur vérifié par le DNS (`class-hosting`).
- Knowledge Graph SEOPress (`class-seopress`).
- Contrôles de complétude dans l'onglet Conformité (`class-checks`, partie juridique).
- Export et import JSON, création des pages, ability `ccrgpd/status`, module de mise à jour.
- Mention sous formulaire (`class-form-notice`) : elle s'accroche au rendu du formulaire par son identifiant, sans rien deviner.

### Transformer : de « publié automatiquement » à « suggéré puis validé »

| Élément | Aujourd'hui | En 6.0 |
|---|---|---|
| Données collectées par formulaire | texte généré d'après les libellés, publié tant que personne ne le remplace | texte proposé, validé une fois, puis figé ; empreinte des champs : si le formulaire change, alerte « formulaire modifié, à revalider » et le texte validé reste publié |
| Finalité et base légale par formulaire | déduites du nom du formulaire, publiées par défaut | proposées à la validation, avec la même alerte |
| Sous-traitants | liste détectée publiée tant que l'onglet n'a jamais été enregistré | liste validée seulement ; une détection hors liste devient une alerte avec un bouton « ajouter » |
| Section Cookies sans WPConsent | le texte dépend de ce que la détection voit (« aucun traceur » ou non) | le texte dépend de la déclaration et de la case « Vérifié » ; un écart avec la détection devient une alerte |
| Ajout automatique à WPConsent des balises vues dans GTM | le plugin écrit dans WPConsent si son réglage « Auto-Update Services » est actif | plus d'écriture automatique ; alerte avec bouton « ajouter à WPConsent » |

### Sortir du plugin vers le skill matrys-audit-recette

Ce sont des outils d'audit, pas de la conformité à publier. Le skill d'audit les fait mieux : il contrôle les sites dans un vrai navigateur, exécute le JavaScript (le scanner du plugin ne le peut pas) et ne tourne que quand on le lance.

- Scanner des pages servies et des conteneurs GTM (`class-scanner`, 686 lignes).
- Domaines tiers non identifiés, polices Google, reCAPTCHA, émojis, Gravatar.
- « Formulaire intégré nulle part » (`class-form-usage`, 80 lignes).
- Recherche de traceurs dans le contenu et les réglages du thème (`CCRGPD_Trackers::detected`, motifs, requête SQL de présélection).
- Scan hebdomadaire, ajout de pages au scan de WPConsent.

Le plugin garde une détection légère, qui lit seulement les extensions actives et leurs réglages (GTM4WP, PixelYourSite, Site Kit, MonsterInsights, extension Matomo, clé Brevo), sans analyser de HTML. Elle alimente les alertes de l'onglet Conformité. Le skill d'audit lit l'état déclaré par l'ability `ccrgpd/status` et le compare à ce qu'il observe dans le navigateur.

Volume retiré : environ 1 300 lignes sur 9 600 (PHP et JS), soit à peu près 15 %. La taille n'est pas le but : le but est qu'une erreur de détection ne puisse plus atteindre une page publique.

## 4. Migration sans changement visible

La mise à jour en 6.0 ne doit modifier aucune page publique d'aucun site.

1. **Gel de l'existant** (migration `DB_VERSION` 6) : ce qui est publié aujourd'hui est enregistré comme réglage.
   - Texte « Données collectées » actuel de chaque formulaire, avec l'empreinte de ses champs.
   - Finalité, base légale et durée de chaque formulaire.
   - Sous-traitants publiés (onglet marqué comme configuré).
   - Traceurs publiés, si la liste ne vient pas de WPConsent.
   - Tout est marqué validé, avec l'origine « migration » (distincte d'une validation faite par une personne) : aucune alerte de relecture sur le parc, rien ne change à l'écran public. L'origine reste visible dans l'onglet et dans l'ability `ccrgpd/status`, pour retrouver plus tard les sites jamais relus.
2. **Contrôle par empreinte** : en fin de migration, l'empreinte de chaque page légale est comparée à la dernière version archivée par la 5.x (mécanisme de `class-versions`). Revenir en arrière automatiquement n'est pas possible proprement (les réglages 5.x et 6.0 ne cohabitent pas) : un écart lève une erreur dans l'onglet Conformité et figure dans le rapport `ccrgpd/status`, la version précédente restant consultable dans l'historique. La garantie avant publication vient du test `tests/migration.sh` (six profils, aucun écart admis) et de la préversion sur préprod. *(Formulation corrigée pendant la réalisation.)*
3. **Nettoyage** : suppression de l'option `ccrgpd_scan`, des transients de détection et des tâches planifiées du scan et de la synchronisation WPConsent.

## 5. Façon de travailler

Ces règles passent avant tout le reste, sinon la 6.0 reproduira le même désordre.

- **Une seule source : le dépôt GitHub.** Claude Desktop et Claude Code repartent de `main`. Plus de zips recopiés par-dessus le dépôt.
- **Tests dans le dépôt**, lancés à chaque push par une GitHub Action : syntaxe PHP, puis rendu des pages légales sur des jeux de réglages types (société, artisan, association, collectivité, avec ou sans WPConsent, hébergeur externe).
- **Pré-version d'abord.** Le module de mise à jour ne lit que la dernière release stable (`/releases/latest`) : une release publiée comme pré-version n'est proposée à aucun site. On l'installe à la main sur 2 ou 3 préprods, on relit mentions et politique, puis on la passe en stable.
- **Une version par semaine au plus**, sauf faille de sécurité ou affirmation juridique fausse.

## 6. Découpage

| Lot | Contenu | Visible sur les sites |
|---|---|---|
| 0 | Tests, GitHub Action, procédure de pré-version | Non |
| 1 | Données collectées, finalité et base légale validées, empreinte des formulaires, migration de gel | Non (contrôle par empreinte) |
| 2 | Sous-traitants et cookies validés, fin de l'écriture automatique dans WPConsent | Non |
| 3 | Retrait du scanner et de la recherche de traceurs, détection légère par extensions, reprise dans le skill d'audit | Non |
| 4 | Découpage de `class-admin` (1 450 lignes) par onglet, nettoyage des constantes devenues inutiles | Non |

Le lot 3 suppose que le skill matrys-audit-recette reprenne les contrôles retirés avant la publication, pour ne rien perdre en couverture.

## 7. Décisions prises

1. **Formulaire jamais validé** (nouveau formulaire après la migration) : phrase générique (« les données que vous saisissez dans ce formulaire ») tant qu'il n'est pas validé, avec une alerte dans l'onglet Conformité. Moins précise, jamais fausse.
2. **Écriture automatique dans WPConsent** : supprimée. Une balise vue mais absente de WPConsent devient une alerte avec un bouton « ajouter à WPConsent ».
3. **Scanner** : retiré complètement du plugin.
4. **Numéro de version** : 6.0.0.
5. **Validation sur le parc** : pas de passe site par site. La migration valide automatiquement ce qui est publié aujourd'hui (origine « migration »). Seuls les formulaires créés ou modifiés après la migration demandent une validation.

## 8. Risques

- **Erreurs actuelles figées** : la validation automatique fige aussi les textes faux publiés aujourd'hui (par exemple une donnée mal classée avant la 5.1.3), et les améliorations futures de l'analyse ne les corrigeront plus. Parade : une relecture des sites à l'occasion de leur audit (le skill d'audit repère l'origine « migration » par l'ability `ccrgpd/status`), sans passe dédiée.
- **Validation jamais faite** : si personne ne valide les formulaires créés ou modifiés après la migration, les alertes s'accumulent et finissent ignorées. Le compteur du menu et l'ability `ccrgpd/status` permettent de suivre le parc, mais il faut un responsable.
- **Couverture perdue** : un traceur chargé hors extension et hors GTM ne sera plus vu par le plugin, seulement par l'audit. C'est assumé : le scanner actuel ne le voit pas non plus quand il est chargé par JavaScript.
- **Migration** : c'est le point le plus délicat. Le contrôle par empreinte et la pré-version sur préprod sont là pour ça.
