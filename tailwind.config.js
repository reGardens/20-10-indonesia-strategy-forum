import animate from "tailwindcss-animate";

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: "class",
    safelist: [
        // Classes generated dynamically by RichTextEditor (stored in DB)
        "font-light",
        "font-medium",
        "font-bold",
    ],
    content: [
        "./resources/views/**/*.blade.php",
        "./resources/js/**/*.vue",
        "./resources/js/**/*.js",
    ],
    theme: {
        container: {
            center: true,
            padding: "2rem",
            screens: {
                "2xl": "1400px",
            },
        },
        extend: {
            fontFamily: {
                sans: [
                    "Montserrat",
                    "ui-sans-serif",
                    "system-ui",
                    "sans-serif",
                ],
                montserrat: ["Montserrat", "sans-serif"],
                arial: ["Arial", "'Arial Rounded MT Bold'", "sans-serif"],
                roboto: ["Roboto", "sans-serif"],
                "space-grotesk": ["'Space Grotesk'", "sans-serif"],
                anton: ["Anton", "sans-serif"],
                // Tipografi editorial ISF (Gaya Politico: DINish [din-2014], Zilla Slab [Jubilat], Georgia/Newsreader):
                dinish: [
                    "DINish",
                    "'Helvetica Neue'",
                    "Helvetica",
                    "Arial",
                    "sans-serif",
                ],
                "zilla-slab": ["'Zilla Slab'", "Georgia", "Times", "serif"],
                // Script / Tulisan Sambung Latin Klasik:
                script: ["'Pinyon Script'", "cursive"],
                // Masthead / Wordmark koran klasik:
                masthead: [
                    "Playfair Display",
                    "Newsreader",
                    "Plantin",
                    "Georgia",
                    "serif",
                ],
                // Headline: Industrial Sans (Politico din-2014 -> DINish / Helvetica Neue)
                // Serif Body Copy: Georgia / Newsreader
                // UI & Body: Industrial Sans (Politico din-2014 -> DINish / Helvetica Neue)
                headline: [
                    "DINish",
                    "'Helvetica Neue'",
                    "Helvetica",
                    "Arial",
                    "sans-serif",
                ],
                serif: [
                    "Georgia",
                    "Newsreader",
                    "Times",
                    "'Times New Roman'",
                    "serif",
                ],
                body: [
                    "DINish",
                    "'Helvetica Neue'",
                    "Helvetica",
                    "Arial",
                    "sans-serif",
                ],
                ui: [
                    "DINish",
                    "'Helvetica Neue'",
                    "Helvetica",
                    "Arial",
                    "sans-serif",
                ],
            },
            colors: {
                // ISF brand identity (from the ISF logo)
                isf: {
                    navy: "#0B1220",
                    panel: "#111A2E",
                    red: "#E10600",
                    "red-dark": "#B30500",
                    silver: "#D1D5DB",
                    white: "#F9FAFB",
                    gray: "#6B7280",
                    amber: "#F59E0B",
                },
                border: "hsl(var(--border))",
                input: "hsl(var(--input))",
                ring: "hsl(var(--ring))",
                background: "hsl(var(--background))",
                foreground: "hsl(var(--foreground))",
                primary: {
                    DEFAULT: "hsl(var(--primary))",
                    foreground: "hsl(var(--primary-foreground))",
                },
                secondary: {
                    DEFAULT: "hsl(var(--secondary))",
                    foreground: "hsl(var(--secondary-foreground))",
                },
                destructive: {
                    DEFAULT: "hsl(var(--destructive))",
                    foreground: "hsl(var(--destructive-foreground))",
                },
                muted: {
                    DEFAULT: "hsl(var(--muted))",
                    foreground: "hsl(var(--muted-foreground))",
                },
                accent: {
                    DEFAULT: "hsl(var(--accent))",
                    foreground: "hsl(var(--accent-foreground))",
                },
                popover: {
                    DEFAULT: "hsl(var(--popover))",
                    foreground: "hsl(var(--popover-foreground))",
                },
                card: {
                    DEFAULT: "hsl(var(--card))",
                    foreground: "hsl(var(--card-foreground))",
                },
            },
            borderRadius: {
                lg: "var(--radius)",
                md: "calc(var(--radius) - 2px)",
                sm: "calc(var(--radius) - 4px)",
            },
            keyframes: {
                "accordion-down": {
                    from: { height: "0" },
                    to: { height: "var(--radix-accordion-content-height)" },
                },
                "accordion-up": {
                    from: { height: "var(--radix-accordion-content-height)" },
                    to: { height: "0" },
                },
            },
            animation: {
                "accordion-down": "accordion-down 0.2s ease-out",
                "accordion-up": "accordion-up 0.2s ease-out",
            },
        },
    },
    plugins: [animate],
};
