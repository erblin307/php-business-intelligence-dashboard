"""
config.py — një vend i vetëm për të gjitha rrugët (paths) dhe konstantet.

PSE ekziston ky file?
Nëse çdo script shkruan vetë "data/raw/spam.csv", atëherë kur ndryshon një folder
duhet t'i ndryshosh në 10 vende. Këtu e ndryshon vetëm një herë.
Në intervistë kjo quhet "single source of truth" ose parimi DRY (Don't Repeat Yourself).
"""

from pathlib import Path

# ----------------------------------------------------------------------------
# RRUGËT (PATHS)
# ----------------------------------------------------------------------------
# __file__ = rruga e këtij file-i (src/config.py)
# .resolve() = e kthen në rrugë absolute
# .parent    = src/
# .parent.parent = rrënja e projektit (ml-text-classifier/)
#
# Përdorim Path në vend të string-jeve sepse funksionon njësoj në Windows/Linux/Mac.
PROJECT_ROOT = Path(__file__).resolve().parent.parent

DATA_DIR = PROJECT_ROOT / "data"
RAW_DATA_DIR = DATA_DIR / "raw"              # CSV-ja origjinale e shkarkuar nga Kaggle
PROCESSED_DATA_DIR = DATA_DIR / "processed"  # CSV e pastruar nga preprocessing
MODELS_DIR = PROJECT_ROOT / "models"         # modelet e ruajtura (.joblib)
REPORTS_DIR = PROJECT_ROOT / "reports"
FIGURES_DIR = REPORTS_DIR / "figures"        # confusion matrix etj.

# File-at konkretë
RAW_DATASET = RAW_DATA_DIR / "spam.csv"
PROCESSED_DATASET = PROCESSED_DATA_DIR / "spam_clean.csv"
BEST_MODEL_PATH = MODELS_DIR / "best_model.joblib"
METRICS_PATH = REPORTS_DIR / "metrics.json"

# ----------------------------------------------------------------------------
# PARAMETRAT E MODELIT
# ----------------------------------------------------------------------------
# random_state = "fara" e gjeneratorit të rastësisë.
# Pa të, çdo ekzekutim ndan të dhënat ndryshe dhe merr accuracy pak të ndryshme.
# Me të, rezultatet janë REPRODUCIBLE — pikë e rëndësishme në intervistë.
RANDOM_STATE = 42

# 20% e të dhënave i lëmë mënjanë për test; modeli nuk i sheh KURRË gjatë trajnimit.
TEST_SIZE = 0.20

# Emrat e kolonave që do të përdorim brenda projektit (i standardizojmë te preprocessing)
TEXT_COLUMN = "text"          # teksti origjinal
CLEAN_TEXT_COLUMN = "clean_text"  # teksti pas pastrimit
LABEL_COLUMN = "label"        # 0 = ham (jo-spam), 1 = spam

# Harta e etiketave: nga tekst -> numër (modelet punojnë vetëm me numra)
LABEL_MAP = {"ham": 0, "spam": 1}
LABEL_NAMES = {0: "HAM (jo-spam)", 1: "SPAM"}


def ensure_dirs() -> None:
    """Krijon folder-at nëse mungojnë, që scriptet të mos dështojnë me FileNotFoundError."""
    for directory in (RAW_DATA_DIR, PROCESSED_DATA_DIR, MODELS_DIR, FIGURES_DIR):
        directory.mkdir(parents=True, exist_ok=True)
