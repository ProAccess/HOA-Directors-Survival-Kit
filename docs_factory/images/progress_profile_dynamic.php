<?php
// Dynamic SVG generator for profile progress button
header('Content-Type: image/svg+xml');
header('Cache-Control: no-cache'); // Disable caching for dynamic content

// Get colors from query parameters or use defaults
$bg_color = $_GET['bg'] ?? '#004075';  // Default blue
$text_color = $_GET['text'] ?? '#ffffff'; // Default white
?>
<svg id="Layer_1" data-name="Layer 1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 211.5 48.24078">
    <defs>
        <style>
            .cls-1 {
                letter-spacing: -.00002em;
            }

            .cls-2 {
                letter-spacing: .00002em;
            }

            .cls-3 {
                letter-spacing: -.02399em;
            }

            .cls-4 {
                letter-spacing: -.006em;
            }

            .cls-5 {
                fill: <?php echo htmlspecialchars($bg_color); ?>;
            }

            .cls-6 {
                fill: <?php echo htmlspecialchars($text_color); ?>;
                font-family: AvenirNextCondensed-DemiBold, 'Avenir Next Condensed';
                font-size: 24px;
                font-weight: 300;
            }
        </style>
    </defs>
    <g>
        <path class="cls-5" d="M2.15479,47.24054l19.12598-22.48633c.31787-.37354.31787-.92236,0-1.2959L2.20654,1.02863h188.33105l19.64989,23.10596-19.64989,23.10596H2.15479Z" />
        <path class="cls-5" d="M190.07541,2.0284l18.79919,22.10619-18.79919,22.10619H4.32083l17.72154-20.83894c.63525-.74697.63525-1.84435,0-2.59132L4.36917,2.0284h185.70624M.01881,0l-.01881.0284h.04297l-.02415-.0284H.01881ZM191,.0284H.04297l20.47585,24.07778L.01881,48.21234l-.01881.02844h191l20.5-24.10619L191,.0284h0Z" />
    </g>
    <text class="cls-6" transform="translate(45.07373 32.59698)">
        <tspan x="0" y="0">C</tspan>
        <tspan class="cls-4" x="11.90381" y="0">re</tspan>
        <tspan class="cls-1" x="29.73584" y="0">ate </tspan>
        <tspan class="cls-3" x="62.42334" y="0">P</tspan>
        <tspan class="cls-4" x="73.72754" y="0">r</tspan>
        <tspan class="cls-2" x="80.95117" y="0">ofile</tspan>
    </text>
</svg>