"""
Run the tuned Random Forest models (ml/models/*.joblib) on one sensor reading.

Usage (from Laravel, preferred):
    python3 predict.py --json '{"risk": {...5 risk features...}, "growth": {...9 growth features...}}'

Usage (old style, still supported):
    python3 predict.py <temperature> <ph> <turbidity> <days_in_culture> <initial_weight>
    Missing trend/history features are filled assuming steady current conditions.

Output (one line):
    <risk>|<weight_g>|<confidence>      e.g.  Warning|142.37|0.903
    risk is Optimal, Warning or Critical. On failure: Error|0|0 (details on stderr).
"""
import json
import os
import sys
import warnings

warnings.filterwarnings('ignore')

import joblib
import numpy as np

BASE = os.path.dirname(os.path.abspath(__file__))
MODELS = os.path.join(BASE, 'ml', 'models')

# Optimal bands, same values as config/aquaculture.php (only used for old-style calls)
OPTIMAL = {'temperature': (26.0, 32.0), 'ph_level': (6.5, 8.5), 'turbidity': (0.0, 50.0)}


def in_band(key, v):
    lo, hi = OPTIMAL[key]
    return 1.0 if lo <= v <= hi else 0.0


def features_from_args(argv):
    temp, ph, turb, days, w0 = (float(x) for x in argv[:5])
    days = max(1.0, days)
    risk = {'temperature': temp, 'ph_level': ph, 'turbidity': turb,
            'temp_change_1h': 0.0, 'ph_swing_24h': 0.0}
    growth = {
        'initial_weight': w0, 'days_in_culture': days, 'cum_degree_days': temp * days,
        'mean_temp_7d': temp, 'mean_ph_7d': ph, 'mean_turbidity_7d': turb,
        'pct_days_temp_optimal': in_band('temperature', temp),
        'pct_days_ph_optimal': in_band('ph_level', ph),
        'pct_days_turbidity_optimal': in_band('turbidity', turb),
    }
    return risk, growth


def main():
    try:
        if len(sys.argv) >= 3 and sys.argv[1] == '--json':
            payload = json.loads(sys.argv[2])
            risk, growth = payload['risk'], payload['growth']
        else:
            risk, growth = features_from_args(sys.argv[1:])

        clf = joblib.load(os.path.join(MODELS, 'rf_risk_classifier.joblib'))
        reg = joblib.load(os.path.join(MODELS, 'rf_growth_regressor.joblib'))

        x_risk = np.array([[float(risk[f]) for f in clf['features']]])
        x_growth = np.array([[float(growth[f]) for f in reg['features']]])

        proba = clf['model'].predict_proba(x_risk)[0]
        idx = int(np.argmax(proba))
        label = clf['classes'][int(clf['model'].classes_[idx])]
        weight = max(float(growth['initial_weight']), float(reg['model'].predict(x_growth)[0]))

        print(f"{label}|{round(weight, 2)}|{round(float(proba[idx]), 3)}")
    except Exception as e:  # never crash the MQTT subscriber
        print(f"predict.py error: {e!r}", file=sys.stderr)
        print("Error|0|0")


if __name__ == '__main__':
    main()
