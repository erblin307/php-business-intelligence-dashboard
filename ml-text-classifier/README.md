# 📩 SMS Spam Classifier — Machine Learning Project

Klasifikues teksti që dallon mesazhet **SPAM** nga ato normale (**HAM**), i ndërtuar me
Python, scikit-learn dhe Streamlit.

> **Statusi:** në ndërtim — HAPI 1/9 (struktura e projektit) i përfunduar.
> README-ja e plotë (me screenshot dhe rezultate) plotësohet te HAPI 9.

---

## Struktura e projektit

```
ml-text-classifier/
├── data/
│   ├── raw/                # spam.csv i shkarkuar nga Kaggle (jo në git)
│   └── processed/          # spam_clean.csv pas pastrimit
├── notebooks/              # eksplorim i të dhënave (EDA)
├── src/
│   ├── __init__.py         # e bën `src` paketë Python
│   ├── config.py           # rrugët + konstantet (single source of truth)
│   ├── preprocessing.py    # HAPI 2-4: pastrim teksti, stopwords, TF-IDF
│   ├── train.py            # HAPI 5: Logistic Regression vs Naive Bayes
│   └── evaluate.py         # HAPI 6: accuracy, precision, recall, confusion matrix
├── models/                 # best_model.joblib (jo në git, rigjenerohet)
├── reports/figures/        # grafikët e gjeneruar
├── app.py                  # HAPI 8: ndërfaqja Streamlit
├── requirements.txt
└── README.md
```

## Instalimi

```bash
cd ml-text-classifier

# 1. Krijo virtual environment (izolon paketat nga sistemi)
python3 -m venv venv
source venv/bin/activate        # Windows: venv\Scripts\activate

# 2. Instalo varësitë
pip install -r requirements.txt
```

## Të dhënat

Shkarko `spam.csv` dhe vendose te `data/raw/` — udhëzimet e plota te
[`data/README.md`](data/README.md).

## Ekzekutimi

```bash
# (do të aktivizohen hap pas hapi)
python -m src.preprocessing    # HAPI 2-4
python -m src.train            # HAPI 5-7
streamlit run app.py           # HAPI 8
```

## Teknologjitë

| Teknologji | Për çfarë |
|---|---|
| pandas | lexim dhe manipulim i dataset-it |
| scikit-learn | TF-IDF, Logistic Regression, Naive Bayes, metrikat |
| NLTK | stopwords, tokenization |
| joblib | ruajtja e modelit të trajnuar |
| Streamlit | ndërfaqja web me parashikim live |
| matplotlib / seaborn | confusion matrix dhe grafikë |
