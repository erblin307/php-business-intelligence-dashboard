"""
app.py — ndërfaqja Streamlit (do të ndërtohet te HAPI 8).

Për momentin është vetëm një placeholder që tregon se struktura e projektit
është e plotë. Ekzekutohet me:  streamlit run app.py
"""

import streamlit as st

st.set_page_config(page_title="SMS Spam Classifier", page_icon="📩")

st.title("📩 SMS Spam Classifier")
st.info(
    "Struktura e projektit u krijua (HAPI 1). "
    "Ndërfaqja e plotë me parashikim live ndërtohet te HAPI 8, "
    "pasi të kemi trajnuar dhe ruajtur modelin."
)
