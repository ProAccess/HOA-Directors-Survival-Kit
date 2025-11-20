<?php
// Dynamic SVG generator for create progress button
header('Content-Type: image/svg+xml');
header('Cache-Control: no-cache');

$bg_color = $_GET['bg'] ?? '#004075';
$text_color = $_GET['text'] ?? '#ffffff';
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
        <path class="cls-3" d="M2.65479,47.10596l19.12598-22.48633c.31787-.37354.31787-.92236,0-1.2959L2.70654.89404h188.33105l19.64989,23.10596-19.64989,23.10596H2.65479Z" />
        <path class="cls-3" d="M190.57541,1.89382l18.79922,22.10619-18.79922,22.10619H4.82086l17.72156-20.83894c.63522-.74697.63522-1.84435,0-2.59132L4.8692,1.89382h185.70621M.51883-.13458l-.01883.0284h.043l-.02417-.0284h0ZM191.5-.10618H.543l20.47583,24.07778L.51883,48.07776l-.01883.02844h191l20.5-24.10619L191.5-.10618h0Z" />
    </g>
    <text class="cls-4" transform="translate(27.9624 32.4624)">
        <tspan x="0" y="0">C</tspan>
        <tspan class="cls-2" x="11.90381" y="0">re</tspan>
        <tspan class="cls-1" x="29.73584" y="0">ate Documents</tspan>
    </text>
</svg>