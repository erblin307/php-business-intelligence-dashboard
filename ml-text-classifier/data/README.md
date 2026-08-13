# Të dhënat (data/)

Ky folder NUK përmban CSV-në në git (shih `.gitignore`) — dataset-et nuk vendosen
zakonisht në repo sepse janë të mëdha dhe kanë licencë të vetën. Shkarkoje ti lokalisht.

## Dataset i zgjedhur: SMS Spam Collection

**Link (Kaggle):** https://www.kaggle.com/datasets/uciml/sms-spam-collection-dataset

**Burimi origjinal (UCI, pa llogari Kaggle):** https://archive.ics.uci.edu/dataset/228/sms+spam+collection

### Si ta shkarkosh

**Varianti A — manual (më i thjeshtë):**
1. Hap linkun e Kaggle-s, kliko **Download** (kërkon llogari falas).
2. Shkarkohet `archive.zip` → hape → brenda është `spam.csv`.
3. Vendose `spam.csv` te: `ml-text-classifier/data/raw/spam.csv`

**Varianti B — me Kaggle CLI:**
```bash
pip install kaggle
# vendos kaggle.json (API token nga Kaggle > Account > Create New API Token) te ~/.kaggle/
kaggle datasets download -d uciml/sms-spam-collection-dataset -p data/raw --unzip
```

### Si duket dataset-i

- ~5,572 rreshta, 2 kolona të përdorshme
- Kodim: `latin-1` (jo utf-8! — përndryshe pandas jep UnicodeDecodeError)
- Kolonat origjinale: `v1` (etiketa: `ham`/`spam`), `v2` (teksti i SMS-it)
- Ka edhe 3 kolona bosh `Unnamed: 2,3,4` që i heqim në preprocessing

| v1   | v2                                                      |
|------|---------------------------------------------------------|
| ham  | Go until jurong point, crazy.. Available only ...        |
| spam | Free entry in 2 a wkly comp to win FA Cup final tkts ... |

**Balanca e klasave:** ~87% ham, ~13% spam → dataset i **çbalancuar**.
Prandaj accuracy vetëm nuk mjafton dhe na duhen precision/recall (shpjegohet te HAPI 6).

### Struktura e folder-it

```
data/
├── raw/         # spam.csv origjinale (e pandryshuar, siç u shkarkua)
└── processed/   # spam_clean.csv (dalje e preprocessing-ut)
```

Rregull i artë: **kurrë mos e modifiko `raw/`**. Nëse gabon në pastrim, thjesht
rikthehesh te origjinali pa e shkarkuar sërish.
