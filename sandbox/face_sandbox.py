"""Small helpers for the Face AI Python sandbox.

Everything here uses only the Python standard library, so it works without
extra packages. Charts are written as SVG files. HTML games and animations can
be written with write_html(). Files are created in the current working
directory, and the web app previews them after the run.
"""

from __future__ import annotations

import html
import json
import math
import os

__all__ = [
    "write_html",
    "write_text",
    "write_json",
    "bar_chart",
    "line_chart",
    "pie_chart",
    "scatter_chart",
]

_COLORS = [
    "#2ec3ad",
    "#7aa8ff",
    "#ffd27a",
    "#ff8b9a",
    "#b58cff",
    "#63efd9",
    "#ffa66b",
    "#8ee36b",
]


def _escape(value) -> str:
    return html.escape(str(value), quote=True)


def _write(filename: str, content: str) -> str:
    filename = os.path.basename(str(filename)) or "output.txt"
    with open(filename, "w", encoding="utf-8") as handle:
        handle.write(content)
    return filename


def write_html(filename: str = "index.html", content: str = "") -> str:
    """Write an HTML file and return its name."""
    return _write(filename, str(content))


def write_text(filename: str = "output.txt", content: str = "") -> str:
    """Write a plain text file and return its name."""
    return _write(filename, str(content))


def write_json(filename: str = "output.json", data=None) -> str:
    """Write JSON and return the file name."""
    return _write(filename, json.dumps(data, indent=2, ensure_ascii=False))


def _svg_start(width: int, height: int, title: str) -> list[str]:
    return [
        f'<svg xmlns="http://www.w3.org/2000/svg" width="{width}" height="{height}" '
        f'viewBox="0 0 {width} {height}" role="img">',
        f"<title>{_escape(title)}</title>",
        f'<rect width="{width}" height="{height}" rx="18" fill="#0b1220"/>',
    ]


def _svg_finish() -> str:
    return "</svg>"


def _title(title: str, width: int) -> str:
    if not title:
        return ""
    return (
        f'<text x="{width / 2:.1f}" y="36" text-anchor="middle" fill="#eaf1ff" '
        f'font-family="system-ui,Segoe UI,Arial" font-size="18" font-weight="700">'
        f"{_escape(title)}</text>"
    )


def _normalise_series(series):
    if not isinstance(series, (list, tuple)) or len(series) == 0:
        raise ValueError("series must be a non-empty list")
    if all(isinstance(value, (int, float)) for value in series):
        return [[float(value) for value in series]]
    return [[float(value) for value in row] for row in series]


def line_chart(
    series,
    labels=None,
    filename: str = "chart.svg",
    title: str = "",
    width: int = 760,
    height: int = 440,
    colors=None,
) -> str:
    """Draw one or more line series as an SVG chart."""
    rows = _normalise_series(series)
    width, height = int(width), int(height)
    pad_l, pad_r, pad_t, pad_b = 58, 26, 58, 52
    plot_w = max(50, width - pad_l - pad_r)
    plot_h = max(50, height - pad_t - pad_b)
    values = [value for row in rows for value in row]
    low, high = min(values), max(values)
    if math.isclose(low, high):
        low, high = low - 1, high + 1
    span = high - low
    palette = list(colors or _COLORS)

    parts = _svg_start(width, height, title or "Line chart")
    parts.append(_title(title, width))
    for step in range(6):
        y = pad_t + plot_h * step / 5
        value = high - span * step / 5
        parts.append(f'<line x1="{pad_l}" y1="{y:.1f}" x2="{pad_l + plot_w}" y2="{y:.1f}" stroke="rgba(255,255,255,.08)" stroke-width="1"/>')
        parts.append(f'<text x="{pad_l - 10}" y="{y + 4:.1f}" text-anchor="end" fill="#8fa2c4" font-family="system-ui,Segoe UI,Arial" font-size="11">{value:.1f}</text>')

    longest = max(len(row) for row in rows)
    for index, row in enumerate(rows):
        color = palette[index % len(palette)]
        points = []
        for i, value in enumerate(row):
            x = pad_l + (plot_w * i / max(1, len(row) - 1))
            y = pad_t + plot_h - ((value - low) / span * plot_h)
            points.append(f"{x:.1f},{y:.1f}")
        parts.append(f'<polyline points="{" ".join(points)}" fill="none" stroke="{color}" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>')
        for point in points:
            x, y = point.split(",")
            parts.append(f'<circle cx="{x}" cy="{y}" r="3.4" fill="{color}"/>')

    if labels:
        for i, label in enumerate(labels[:longest]):
            if longest > 1:
                x = pad_l + plot_w * i / (longest - 1)
            else:
                x = pad_l
            parts.append(f'<text x="{x:.1f}" y="{height - 24}" text-anchor="middle" fill="#8fa2c4" font-family="system-ui,Segoe UI,Arial" font-size="11">{_escape(label)}</text>')

    if len(rows) > 1:
        for index, row in enumerate(rows):
            color = palette[index % len(palette)]
            x = pad_l + index * 120
            y = height - 8
            parts.append(f'<rect x="{x}" y="{y - 9}" width="26" height="4" rx="2" fill="{color}"/>')
            parts.append(f'<text x="{x + 32}" y="{y - 3}" fill="#c6d4ec" font-family="system-ui,Segoe UI,Arial" font-size="11">Series {index + 1}</text>')

    parts.append(_svg_finish())
    return _write(filename, "".join(parts))


def bar_chart(
    values,
    labels=None,
    filename: str = "chart.svg",
    title: str = "",
    width: int = 760,
    height: int = 440,
    color: str = "#2ec3ad",
) -> str:
    """Draw a bar chart as an SVG file."""
    values = [float(value) for value in values]
    if not values:
        raise ValueError("values must not be empty")
    width, height = int(width), int(height)
    pad_l, pad_r, pad_t, pad_b = 58, 26, 58, 58
    plot_w = max(50, width - pad_l - pad_r)
    plot_h = max(50, height - pad_t - pad_b)
    low, high = min(0.0, min(values)), max(0.0, max(values))
    if math.isclose(low, high):
        high = low + 1
    span = high - low

    parts = _svg_start(width, height, title or "Bar chart")
    parts.append(_title(title, width))
    for step in range(6):
        y = pad_t + plot_h * step / 5
        value = high - span * step / 5
        parts.append(f'<line x1="{pad_l}" y1="{y:.1f}" x2="{pad_l + plot_w}" y2="{y:.1f}" stroke="rgba(255,255,255,.08)" stroke-width="1"/>')
        parts.append(f'<text x="{pad_l - 10}" y="{y + 4:.1f}" text-anchor="end" fill="#8fa2c4" font-family="system-ui,Segoe UI,Arial" font-size="11">{value:.1f}</text>')

    slot = plot_w / len(values)
    bar_w = min(64.0, slot * 0.62)
    zero_y = pad_t + plot_h - ((0 - low) / span * plot_h)
    for i, value in enumerate(values):
        x = pad_l + slot * i + (slot - bar_w) / 2
        y = pad_t + plot_h - ((value - low) / span * plot_h)
        top, bottom = (y, zero_y) if y <= zero_y else (zero_y, y)
        height_bar = max(1.0, bottom - top)
        parts.append(f'<rect x="{x:.1f}" y="{top:.1f}" width="{bar_w:.1f}" height="{height_bar:.1f}" rx="7" fill="{color}" opacity=".9"/>')
        parts.append(f'<text x="{x + bar_w / 2:.1f}" y="{top - 7:.1f}" text-anchor="middle" fill="#eaf1ff" font-family="system-ui,Segoe UI,Arial" font-size="11">{value:g}</text>')
        if labels and i < len(labels):
            parts.append(f'<text x="{x + bar_w / 2:.1f}" y="{height - 26}" text-anchor="middle" fill="#8fa2c4" font-family="system-ui,Segoe UI,Arial" font-size="11">{_escape(labels[i])}</text>')

    parts.append(_svg_finish())
    return _write(filename, "".join(parts))


def pie_chart(
    values,
    labels=None,
    filename: str = "chart.svg",
    title: str = "",
    width: int = 760,
    height: int = 440,
) -> str:
    """Draw a pie chart as an SVG file."""
    values = [float(value) for value in values]
    if not values or sum(values) <= 0:
        raise ValueError("values must contain positive numbers")
    width, height = int(width), int(height)
    total = sum(values)
    cx, cy = width * 0.38, height * 0.55
    radius = min(width, height) * 0.32
    angle = -math.pi / 2

    parts = _svg_start(width, height, title or "Pie chart")
    parts.append(_title(title, width))
    for index, value in enumerate(values):
        slice_angle = 2 * math.pi * value / total
        end = angle + slice_angle
        large = 1 if slice_angle > math.pi else 0
        x1, y1 = cx + radius * math.cos(angle), cy + radius * math.sin(angle)
        x2, y2 = cx + radius * math.cos(end), cy + radius * math.sin(end)
        color = _COLORS[index % len(_COLORS)]
        if len(values) == 1:
            parts.append(f'<circle cx="{cx:.1f}" cy="{cy:.1f}" r="{radius:.1f}" fill="{color}"/>')
        else:
            parts.append(f'<path d="M {cx:.1f} {cy:.1f} L {x1:.1f} {y1:.1f} A {radius:.1f} {radius:.1f} 0 {large} 1 {x2:.1f} {y2:.1f} Z" fill="{color}" stroke="#0b1220" stroke-width="2"/>')
        angle = end

    lx = width * 0.72
    ly = height * 0.30
    for index, value in enumerate(values):
        color = _COLORS[index % len(_COLORS)]
        label = labels[index] if labels and index < len(labels) else f"Item {index + 1}"
        percent = value / total * 100
        parts.append(f'<rect x="{lx:.1f}" y="{ly + index * 26:.1f}" width="14" height="14" rx="4" fill="{color}"/>')
        parts.append(f'<text x="{lx + 22:.1f}" y="{ly + 12 + index * 26:.1f}" fill="#c6d4ec" font-family="system-ui,Segoe UI,Arial" font-size="12">{_escape(label)} — {percent:.1f}%</text>')

    parts.append(_svg_finish())
    return _write(filename, "".join(parts))


def scatter_chart(
    points,
    labels=None,
    filename: str = "chart.svg",
    title: str = "",
    width: int = 760,
    height: int = 440,
    color: str = "#7aa8ff",
) -> str:
    """Draw a scatter chart from (x, y) pairs as an SVG file."""
    pairs = [(float(x), float(y)) for x, y in points]
    if not pairs:
        raise ValueError("points must not be empty")
    width, height = int(width), int(height)
    pad_l, pad_r, pad_t, pad_b = 58, 26, 58, 52
    plot_w = max(50, width - pad_l - pad_r)
    plot_h = max(50, height - pad_t - pad_b)
    xs = [x for x, _ in pairs]
    ys = [y for _, y in pairs]
    min_x, max_x = min(xs), max(xs)
    min_y, max_y = min(ys), max(ys)
    if math.isclose(min_x, max_x):
        max_x = min_x + 1
    if math.isclose(min_y, max_y):
        max_y = min_y + 1

    parts = _svg_start(width, height, title or "Scatter chart")
    parts.append(_title(title, width))
    for step in range(6):
        y = pad_t + plot_h * step / 5
        parts.append(f'<line x1="{pad_l}" y1="{y:.1f}" x2="{pad_l + plot_w}" y2="{y:.1f}" stroke="rgba(255,255,255,.08)" stroke-width="1"/>')
    for x, y in pairs:
        px = pad_l + (x - min_x) / (max_x - min_x) * plot_w
        py = pad_t + plot_h - (y - min_y) / (max_y - min_y) * plot_h
        parts.append(f'<circle cx="{px:.1f}" cy="{py:.1f}" r="5" fill="{color}" opacity=".85"/>')

    parts.append(_svg_finish())
    return _write(filename, "".join(parts))
