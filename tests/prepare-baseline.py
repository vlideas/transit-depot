import sys, zipfile
from pathlib import Path
root = Path(__file__).resolve().parents[1]
target = Path(sys.argv[1])
with zipfile.ZipFile(root / 'asset/transit-depot-0.3.0.zip') as archive:
    for source, dest in [('class-i18n.php', 'baseline-i18n.php'), ('class-app.php', 'baseline-app.php')]:
        text = archive.read('transit-depot/includes/' + source).decode()
        text = text.replace('class I18n {', 'class I18nBaseline {').replace('class App {', 'class AppBaseline {').replace('I18n::', 'I18nBaseline::')
        (target / dest).write_text(text)
