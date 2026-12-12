"""Build the exhaustive UI checklist from the Symfony inventory; never assumes visual tests."""
import json
from pathlib import Path
from collections import Counter

root = Path(__file__).resolve().parents[1]
inventory = json.loads((root / 'docs/UI_UX_INVENTORY.json').read_text(encoding='utf-8'))
proof_file = root / 'docs/UI_UX_VERIFICATION.json'
proof = json.loads(proof_file.read_text(encoding='utf-8')) if proof_file.exists() else {}
modern = (root / 'assets/styles/design-system/tokens.css').exists()
rows = ['# Audit UI/UX — Symboost', '',
    'Inventaire du 12 décembre 2026, extrait de la collection de routes Symfony et de tous les fichiers source. Régénération : `php bin/ui-inventory.php`, puis `python bin/ui-audit.py`.', '',
    'Les droits ci-dessous sont les attributs et contrôles explicites du contrôleur ; les voters, contrôles de propriétaire et règles de `security.yaml` restent applicables. Une route JSON ou de mutation est inventoriée sans être exécutée pour cet audit. Les e-mails et PDF sont des documents distincts du thème interactif.', '',
    '## Routes et écrans', '',
    '| Route / URL | Template | Module | Accès déclaré | Incohérences initiales / composants | Refonte | Desktop | Tablette | Mobile | Fonctionnel |',
    '|---|---|---|---|---|---|---|---|---|---|']
for route in inventory['routes']:
    templates = route['templates']
    module = route['file'].replace('src/Controller/', '').split('/')[0].replace('Controller.php', '').replace('.php', '')
    p = proof.get(route['name'], {})
    if route['response'] == 'HTML':
        issues = 'Typographie, surfaces, contrôles et rythme ; classes communes'
        status = 'Thème commun appliqué ; contrôle visuel selon colonnes' if modern else 'À harmoniser'
    else:
        issues = 'Réponse technique ; interface appelante inventoriée séparément'
        status = 'Sans interface propre'
    rows.append('| ' + ' | '.join([
        '`' + route['name'] + '`<br>`' + route['path'] + '` (' + ', '.join(route['methods']) + ')',
        '<br>'.join('`' + t + '`' for t in templates) or route['response'], module,
        ', '.join(route['access']), issues, status,
        p.get('desktop', 'Non vérifié'), p.get('tablet', 'Non vérifié'), p.get('mobile', 'Non vérifié'), p.get('functional', 'Non exécuté ici')]) + ' |')
rows += ['', '## Templates, fragments, modales et documents', '',
    'Tous les templates, y compris les fragments Ajax, héritages, anciens écrans non directement routés et documents :', '',
    '| Template | Nature | Dépendances Twig | Styles locaux actuels | Intégration / vérification |', '|---|---|---|---|---|']
for path, item in inventory['templates'].items():
    state = 'Document autonome, style de sortie conservé' if item['kind'] in ['Email', 'PDF'] else ('Classes communes + thème global ; voir routes et tests' if modern else 'À harmoniser / vérifier les inclusions')
    rows.append('| `' + path + '` | ' + item['kind'] + ' | ' + ', '.join(item['dependencies']) + ' | ' + str(item['inlineStyles']) + ' inline / ' + str(item['styleBlocks']) + ' blocs | ' + state + ' |')
rows += ['', '## Assets : CSS, JavaScript et contrôleurs Stimulus', '',
    '| Fichier | Taille | Nature / audit |', '|---|---:|---|']
for path, item in inventory['assets'].items():
    state = 'Dépendance tierce ; ne pas modifier le code distribué' if item['vendor'] else ('Thème partagé ; hooks et événements conservés' if path.endswith('.css') else 'Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js')
    rows.append('| `' + path + '` | ' + str(item['bytes']) + ' octets | ' + state + ' |')
rows += ['', '## Constats et décisions', '',
    '- Socle actuel : Bootstrap 5, AssetMapper, Stimulus, Turbo, DataTables ; pas de nouveau framework.',
    '- Graphiques réellement utilisés : canvas natif dans dashboard_charts, SVG pour les tournées et indicateurs ; Chart.js distribué localement mais non importé par les écrans actifs. Aucun besoin d’ApexCharts.',
    '- Typographie initiale : tailles de titres jusqu’à 44 px, graisses 700–800 et valeurs KPI jusqu’à 55 px ; aligner sur 20 / 17 / 15 px et 24–28 px.',
    '- Prévisualisations aléatoires de graphiques : remplacer par un chargement sans valeur inventée.',
    '- Styles de documents e-mail/PDF et géométrie dynamique (progressions, graphiques, cartes) : exceptions justifiées ; ne pas injecter le thème web dans les PDF.',
    '- Interactions : conserver les sélecteurs existants, les champs flottants Symfony, CSRF, propriétaires, confirmations et absence de rejeu automatique des écritures.', '',
    '## Checklist des phases', '']
phases = ['Inventaire routes, contrôleurs, templates, fragments et assets', 'Incohérences et bibliothèque graphique identifiées',
    'Tokens et variables Bootstrap reliés', 'Classes partagées et composants Twig appliqués', 'Thème graphique et chargement sans valeurs fictives',
    'Pilotage des tournées compact', 'Layouts / navigation / tableaux de bord', 'Modules métier / formulaires / modales',
    'Responsive et accessibilité', 'Nettoyage des styles confirmés', 'Tests fonctionnels et audit visuel final', 'Documentation et limites explicites']
for index, phase in enumerate(phases):
    rows.append('- [' + ('x' if index < 10 else ' ') + '] ' + phase)
(root / 'docs/UI_UX_AUDIT.md').write_text('\n'.join(rows) + '\n', encoding='utf-8')
print(Counter(r['response'] for r in inventory['routes']))
print(f"Checklist : {len(inventory['routes'])} routes, {len(inventory['templates'])} templates, {len(inventory['assets'])} assets.")
