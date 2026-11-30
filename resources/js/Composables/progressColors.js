/*
 * Color de avance tipo "barra de vida": rojo (bajo) → naranja → amarillo →
 * lima → verde (100%). Se interpola entre los puntos para obtener tonos
 * intermedios suaves sin depender de clases dinámicas de Tailwind.
 */
const PROGRESS_STOPS = [
    { at: 0, rgb: [239, 68, 68] },    // red-500
    { at: 25, rgb: [249, 115, 22] },  // orange-500
    { at: 50, rgb: [234, 179, 8] },   // yellow-500
    { at: 78, rgb: [132, 204, 22] },  // lime-500
    { at: 100, rgb: [34, 197, 94] },  // green-500
];

const clamp = (value) => Math.min(Math.max(Number(value) || 0, 0), 100);

/**
 * Devuelve el color RGB interpolado para un porcentaje de avance.
 */
export function progressRgb(percentage) {
    const value = clamp(percentage);
    let lower = PROGRESS_STOPS[0];
    let upper = PROGRESS_STOPS[PROGRESS_STOPS.length - 1];

    for (let index = 0; index < PROGRESS_STOPS.length - 1; index++) {
        if (value >= PROGRESS_STOPS[index].at && value <= PROGRESS_STOPS[index + 1].at) {
            lower = PROGRESS_STOPS[index];
            upper = PROGRESS_STOPS[index + 1];
            break;
        }
    }

    const span = upper.at - lower.at || 1;
    const ratio = (value - lower.at) / span;

    return lower.rgb.map((channel, index) =>
        Math.round(channel + (upper.rgb[index] - channel) * ratio)
    );
}

/**
 * Color sólido (`rgb(...)`) para el texto del porcentaje.
 */
export function progressColor(percentage) {
    const [red, green, blue] = progressRgb(percentage);

    return `rgb(${red}, ${green}, ${blue})`;
}

/**
 * Degradado del relleno de la barra para el porcentaje actual.
 */
export function progressGradient(percentage) {
    const [red, green, blue] = progressRgb(percentage);
    const lighten = (channel) => Math.min(channel + 34, 255);

    return `linear-gradient(90deg, rgb(${lighten(red)}, ${lighten(green)}, ${lighten(blue)}), rgb(${red}, ${green}, ${blue}))`;
}
