<?php
// Dynamic SVG generator for publish progress button
header('Content-Type: image/svg+xml');
header('Cache-Control: no-cache');

$bg_color = $_GET['bg'] ?? '#004075';
$text_color = $_GET['text'] ?? '#ffffff';
?>
<svg id="Layer_1" data-name="Layer 1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 211 48.5">
    <defs>
        <style>
            .cls-1 {
                letter-spacing: -.02em;
            }

            .cls-2 {
                letter-spacing: -.04399em;
            }

            .cls-3 {
                fill: <?php echo htmlspecialchars($bg_color); ?>;
            }

            .cls-4 {
                fill: <?php echo htmlspecialchars($text_color); ?>;
                font-family: AvenirNextCondensed-DemiBold, 'Avenir Next Condensed';
                font-size: 24px;
                font-weight: 300;
            }
        </style>
    </defs>
    <g>
        <path class="cls-3" d="M1.65332,47.60596l19.12695-22.48633c.31738-.37354.31738-.92236,0-1.2959L1.70605,1.39404h188.33203l19.64939,23.10596-19.64939,23.10596H1.65332Z" />
        <path class="cls-3" d="M189.57544,2.39382l18.79919,22.10619-18.79919,22.10619H3.82086l17.7215-20.83894c.63525-.74697.63525-1.84435,0-2.59132L3.86914,2.39382h185.7063M-.4812.36542l-.0188.0284h.04297l-.02417-.0284H-.4812ZM190.5.39382H-.45703l20.47583,24.07778L-.4812,48.57776l-.0188.02844h191l20.5-24.10619L190.5.39382h0Z" />
    </g>
    <text class="cls-4" transform="translate(69.54541 32.9624)">
        <tspan class="cls-2" x="0" y="0">P</tspan>
        <tspan class="cls-1" x="10.82422" y="0">ublish</tspan>
    </text>
</svg>