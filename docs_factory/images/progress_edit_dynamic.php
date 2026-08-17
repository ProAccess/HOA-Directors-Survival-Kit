<?php
// Dynamic SVG generator for edit progress button
header('Content-Type: image/svg+xml');
header('Cache-Control: no-cache');

$bg_color = $_GET['bg'] ?? '#004075';
$text_color = $_GET['text'] ?? '#ffffff';
?>
<svg id="Layer_1" data-name="Layer 1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 212 48.125">
    <defs>
        <style>
            .cls-1 {
                fill: <?php echo htmlspecialchars($bg_color); ?>;
            }

            .cls-2 {
                fill: <?php echo htmlspecialchars($text_color); ?>;
                font-family: AvenirNextCondensed-DemiBold, 'Avenir Next Condensed';
                font-size: 24px;
                font-weight: 300;
            }
        </style>
    </defs>
    <g>
        <path class="cls-1" d="M2.15479,47.125l19.12598-22.48633c.31787-.37354.31787-.92236,0-1.2959L2.20654.99487h188.33105l19.64989,23.10596-19.64989,23.10596H2.15479Z" />
        <path class="cls-1" d="M190.07541,1.99463l18.79919,22.10619-18.79919,22.10619H4.32083l17.72154-20.83894c.63525-.74697.63525-1.84435,0-2.59132L4.36917,1.99463h185.70624M.01881-.02381l-.01881.0284h.04297l-.02415-.0284H.01881ZM191,.99487H.04297l20.47585,24.07778L.01881,49.15082l-.01881.02844h191l20.5-24.10619L191,.99487h0Z" />
    </g>
    <text class="cls-2" transform="translate(35.2666 32.5874)">
        <tspan x="0" y="0">Edit Documents</tspan>
    </text>
</svg>