"""Generate portable saturated-vapour (dew) P-T tables. Requires CoolProp==7.2.0.

Pressure is absolute bar. Temperature spacing is 0.25 C; runtime uses log-pressure
interpolation, never extrapolation. Generated data, not CoolProp, ships at runtime.
"""
import json
import math
from pathlib import Path
import CoolProp
from CoolProp.CoolProp import PropsSI

ROOT = Path(__file__).resolve().parents[1]
FLUIDS = {
    "R-22": "R22", "R-134a": "R134a", "R-410A": "R410A", "R-407C": "R407C",
    "R-32": "R32", "R-404A": "R404A", "R-507A": "R507A", "R-290": "Propane",
    "R-600a": "IsoButane", "R-717": "Ammonia", "R-744": "CarbonDioxide",
    "R-1234yf": "R1234yf", "R-1234ze(E)": "R1234ze(E)",
}

assert CoolProp.__version__ == "7.2.0", "Use the pinned generator version."
result = {"source": "CoolProp", "version": CoolProp.__version__, "quality": 1,
          "pressure": "bar absolute", "temperature": "C",
          "reference": "https://coolprop.org/coolprop/HighLevelAPI.html", "fluids": {}}
for label, fluid in FLUIDS.items():
    minimum = max(-80, math.ceil((PropsSI("Tmin", fluid) - 273.15 + .01) * 4) / 4)
    maximum = min(80, math.floor((PropsSI("Tcrit", fluid) - 273.15 - 2) * 4) / 4)
    points = []
    for i in range(round((maximum - minimum) * 4) + 1):
        temp = minimum + i / 4
        pressure = PropsSI("P", "T", temp + 273.15, "Q", 1, fluid) / 100000
        assert math.isfinite(pressure) and pressure > 0
        assert not points or pressure > points[-1][1]
        points.append([temp, round(pressure, 8)])
    result["fluids"][label] = points

raw = json.dumps(result, ensure_ascii=False, separators=(",", ":"))
(ROOT / "resources/maintenance/reference/refrigerant-pt.json").write_text(raw + "\n", encoding="utf-8")
(ROOT / "assets/maintenance/reference/refrigerant-pt.js").write_text("export const PT_DATA = " + raw + ";\n", encoding="utf-8")
print(f"Generated {len(FLUIDS)} dew-point tables.")
