# Polices des diapositives (KAN-128)

Les deux polices de la charte, incluses dans le PPTX d'une messe (`App\Support\MassSlideDeck`, `App\Support\PptxFonts`) pour
qu'il s'affiche pareil sur un ordinateur qui ne les a pas. Seuls les styles employés par les diapositives partent dans le
fichier. Toutes deux sont sous licence SIL Open Font License 1.1 (fichiers `LICENSE-*`), qui permet de les inclure dans un
document.

| Fichiers | Origine |
|---|---|
| `CormorantGaramond-Regular.ttf`, `-Italic`, `-Bold`, `-BoldItalic` | Cormorant Garamond 4.001, paquet `@fontsource/cormorant-garamond` 5.3.0 du front, graisses 400 et 700, droites et italiques, jeu de caractères `latin` (celui du français). Fontsource ne livre que des WOFF : les tables ont été recopiées telles quelles dans un TTF, sans toucher aux glyphes |
| `SourceSans3-Regular.ttf`, `-It`, `-Bold`, `-BoldIt` | Source Sans 3 3.052, dépôt officiel d'Adobe (`adobe-fonts/source-sans`, branche `release`, dossier `TTF/`), tels quels |

Un caractère absent du jeu `latin` de Cormorant Garamond (lettre d'une autre langue que le français) est remplacé par
PowerPoint, comme dans le navigateur quand le jeu `latin-ext` n'est pas chargé.
