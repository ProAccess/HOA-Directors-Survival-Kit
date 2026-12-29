# Third-Party Software Attributions

The HOA Directors' Survival Kit includes open-source software, typefaces, and
publishing tools created by the projects and contributors credited below. We
are grateful for their work.

Each component remains subject to its own license. This notice identifies
copyright holders and license terms; it does not replace the license files or
notices distributed with each component. Anyone redistributing a component
must follow its license and include any required notices.

Versions are listed when they are fixed or otherwise identified. Some assets
and build-time packages may change between releases; consult the applicable
release's package notices for its exact versions and terms.

This table-form inventory is for maintainers. The prose-form notice included
in the [Users Guide](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/user/Third_Party_Software_Attributions.md)
is the publication-ready version.

## Web application libraries

Unless otherwise indicated, these libraries use the [MIT License](#mit-license).

| Library | Version and use | Copyright / attribution | License and source |
| --- | --- | --- | --- |
| Bootstrap | 4.4.1 CSS/JavaScript and 4.0.0 CSS, local | Copyright 2011-2019 The Bootstrap Authors and Twitter, Inc. (4.4.1); copyright 2011-2018 The Bootstrap Authors and Twitter, Inc. (4.0.0) | [Bootstrap](https://github.com/twbs/bootstrap); MIT |
| BootstrapVue | 2.23.1, local | Copyright 2016-2022 BootstrapVue; see the package license for the complete notice | [License](https://unpkg.com/bootstrap-vue@2.23.1/LICENSE); MIT |
| jQuery | 3.5.1, local | Copyright JS Foundation and other contributors | [License](https://unpkg.com/jquery@3.5.1/LICENSE.txt); MIT |
| Popper.js | 1.16.1, local | Copyright 2016 Federico Zivolo and contributors | [License](https://github.com/floating-ui/floating-ui/blob/v1.16.1/LICENSE.md); MIT; full notice also appears in `js/popper.js` |
| Vue.js | 2.7.16, local | Copyright 2013-present Yuxi (Evan) You | [License](https://unpkg.com/vue@2.7.16/LICENSE); MIT |
| js-yaml | 4.1.0, CDN | Copyright 2011-2015 Vitaly Puzrin | [License](https://raw.githubusercontent.com/nodeca/js-yaml/4.1.0/LICENSE); MIT |
| EasyMDE | 2.18.0, local editor bundle | Copyright 2015 Sparksuite, Inc.; copyright 2017 Jeroen Akkerman | [License](https://unpkg.com/easymde@2.18.0/LICENSE); MIT |
| CodeMirror | 5.65.9, included in EasyMDE | Copyright 2017 Marijn Haverbeke and others | [License](https://unpkg.com/codemirror@5.65.9/LICENSE); MIT |
| CodeMirror Spell Checker | 1.1.2, included in EasyMDE | Copyright 2015 Wes Cossick | [License](https://unpkg.com/codemirror-spell-checker@1.1.2/LICENSE); MIT |
| Marked | Included in EasyMDE 2.18.0 (Marked 4.x) | Copyright 2018-present MarkedJS; copyright 2011-2018 Christopher Jeffrey | [License](https://unpkg.com/marked@4.1.0/LICENSE.md); MIT |
| typo-js | Included in EasyMDE 2.18.0 | Copyright Christopher Finke | [Typo.js project](https://github.com/cfinke/Typo.js); BSD 3-Clause |
| English Hunspell dictionary | The English dictionary files are part of the spell-checker resources; spell-checking is disabled by default | Derived from SCOWL, collective copyright 2000-2018 Kevin Atkinson, and Ispell, copyright Geoff Kuenning; see the [dictionary attribution and license notes](https://github.com/cfinke/Typo.js/blob/master/typo/dictionaries/en_US/README.md) | These files are fetched only if spell-checking is enabled |
| FileSaver.js | 2.0.5, CDN | Copyright 2016 Eli Grey | [License](https://unpkg.com/file-saver@2.0.5/LICENSE.md); MIT |
| JSZip | 3.10.1, loaded from a CDN when needed | Copyright 2009-2016 Stuart Knightley, David Duponchel, Franz Buchinger, and António Afonso | [License](https://raw.githubusercontent.com/Stuk/jszip/v3.10.1/LICENSE.markdown); MIT or GPL version 3, at the user's choice |
| pako | Bundled inside JSZip 3.10.1 | Copyright 2014-2017 Vitaly Puzrin and Andrei Tuputcyn | [License and notices](https://github.com/nodeca/pako/blob/master/LICENSE); MIT, with zlib-derived code notices |
| lie | JSZip 3.10.1 bundle, 3.3.0 | Copyright 2014-2018 Calvin Metcalf and Jordan Harband | [Project](https://github.com/calvinmetcalf/lie); MIT |
| immediate | JSZip 3.10.1 bundle, 3.0.6 | Copyright 2012 Barnesandnoble.com, LLC, Donavon West, Domenic Denicola, and Brian Cavalier | [License](https://github.com/calvinmetcalf/immediate/blob/master/LICENSE.txt); MIT |
| setimmediate | JSZip 3.10.1 bundle, 1.0.5 | Copyright 2012 Barnesandnoble.com, LLC, Donavon West, and Domenic Denicola | [License](https://github.com/YuzuJS/setImmediate/blob/master/LICENSE.txt); MIT |
| readable-stream | Bundled inside JSZip 3.10.1 | Copyright Node.js contributors; includes Joyent, Inc. and other Node contributors | [License](https://github.com/nodejs/readable-stream/blob/main/LICENSE); MIT |
| PDF.js | 3.11.174, CDN | Copyright 2023 Mozilla Foundation, as stated in the distributed JavaScript | [Apache License 2.0](https://www.apache.org/licenses/LICENSE-2.0); [PDF.js](https://github.com/mozilla/pdf.js) |
| Chart.js | 4.4.0, CDN | Copyright 2014-2022 Chart.js Contributors | [License](https://raw.githubusercontent.com/chartjs/Chart.js/v4.4.0/LICENSE.md); MIT |
| @kurkle/color | Bundled inside Chart.js 4.4.0 | Copyright 2018-2021 Jukka Kurkela | [License](https://unpkg.com/@kurkle/color@0.3.2/LICENSE.md); MIT |
| tsParticles Confetti and bundled @tsparticles modules | Confetti 3.0.3; modules include basic, engine, emitters, motion, cards, emoji, heart, image, polygon, square, star, life, roll, rotate, tilt, and wobble | Copyright 2020 Matteo Bruni | [License](https://unpkg.com/@tsparticles/confetti@3.0.3/LICENSE); MIT |

The application uses Font Awesome Free 6.0.0 and 5.15.4, as well as a Font
Awesome kit. Attribute these assets to **Font Awesome by Dave Gandy /
Fonticons, Inc.** The
[free license](https://fontawesome.com/license/free) applies CC BY 4.0 to
icons, SIL OFL 1.1 to fonts, or MIT to code. The kit URL does not identify its
version or selected assets; verify its published kit contents for a release.

Google Material Icons and Material Symbols are loaded from Google Fonts.
Attribute them to Google; the Material Design Icons are available under the
[Apache License 2.0](https://github.com/google/material-design-icons/blob/master/LICENSE).
The served font files are not version-pinned.

## PHP libraries

The application uses the following PHP packages. Each is licensed under MIT;
the linked project repositories provide their full license and contributor
notices.

| Package | Version | Copyright notice |
| --- | --- | --- |
| [psr/cache](https://github.com/php-fig/cache) | 3.0.0 | Copyright 2015 PHP Framework Interoperability Group |
| [psr/container](https://github.com/php-fig/container) | 2.0.2 | Copyright 2013-2016 container-interop; copyright 2016 PHP Framework Interoperability Group |
| [psr/log](https://github.com/php-fig/log) | 3.0.2 | Copyright 2012 PHP Framework Interoperability Group |
| [symfony/cache](https://github.com/symfony/cache) | 7.3.2 | Copyright 2016-present Fabien Potencier |
| [symfony/cache-contracts](https://github.com/symfony/cache-contracts) | 3.6.0 | Copyright 2018-present Fabien Potencier |
| [symfony/deprecation-contracts](https://github.com/symfony/deprecation-contracts) | 3.6.0 | Copyright 2020-present Fabien Potencier |
| [symfony/expression-language](https://github.com/symfony/expression-language) | 6.4.24 | Copyright 2004-present Fabien Potencier |
| [symfony/polyfill-ctype](https://github.com/symfony/polyfill-ctype) | 1.37.0 | Copyright 2018-present Fabien Potencier |
| [symfony/service-contracts](https://github.com/symfony/service-contracts) | 3.6.0 | Copyright 2018-present Fabien Potencier |
| [symfony/var-exporter](https://github.com/symfony/var-exporter) | 7.3.3 | Copyright 2018-present Fabien Potencier |
| [symfony/yaml](https://github.com/symfony/yaml) | 6.4.49 | Copyright 2004-present Fabien Potencier |

## Typefaces

The following bundled typefaces use the SIL Open Font License 1.1 (OFL).
Their full license texts accompany the font files. Some typefaces are also
used in generated documents; Noto Sans Symbols 2 is distributed as a subset,
and Poppins, Tinos, and Mea Culpa have additional prepared PDF copies.

| Font | Copyright / attribution | Included license |
| --- | --- | --- |
| Cormorant SC | Copyright 2015 the Cormorant Project Authors | SIL OFL 1.1 |
| Encode Sans Semi Condensed | Copyright 2012 The Encode Project Authors; reserved font name "Encode Sans" | SIL OFL 1.1 |
| Mea Culpa | Copyright 2003-2021 The Mea Culpa Project Authors | SIL OFL 1.1 |
| Noto Sans | Copyright 2022 The Noto Project Authors | SIL OFL 1.1 |
| Noto Sans Symbols 2 | Copyright 2022 The Noto Project Authors | SIL OFL 1.1 |
| Oswald | Copyright 2016 The Oswald Project Authors | SIL OFL 1.1 |
| Poppins | Copyright 2020 The Poppins Project Authors | SIL OFL 1.1 |
| Tinos | Copyright 2026 The Tinos Project Authors | SIL OFL 1.1 |

Open Sans may be supplied by the operating system and is also loaded from
Google Fonts for cover editing. Its upstream notice credits copyright 2020 The
Open Sans Project Authors; see the [Open Sans OFL](https://raw.githubusercontent.com/googlefonts/opensans/main/OFL.txt).
The other Google Fonts families referenced by the cover editor are covered by
the corresponding font entries above; served versions may vary.

## Document publishing and server software

The following software supports the application, document conversion, and
delivery of published documents. Each component is subject to its own license.

| Component | Use | Copyright / attribution and license |
| --- | --- | --- |
| PHP | Application runtime (8.2) | The PHP Group; [PHP License 3.01](https://github.com/php/php-src/blob/PHP-8.2/LICENSE) |
| Apache HTTP Server | Web server | Apache Software Foundation; [Apache License 2.0](https://www.apache.org/licenses/LICENSE-2.0) |
| R | Document rendering runtime | R Core Team and contributors; [GPL-2.0 or GPL-3.0](https://github.com/wch/r-source/blob/trunk/COPYING) |
| Pandoc | Document conversion | Copyright 2006-present John MacFarlane and contributors; [GPL-2.0-or-later](https://github.com/jgm/pandoc/blob/main/COPYING.md). Some individual Pandoc files have separate notices listed in its [copyright file](https://github.com/jgm/pandoc/blob/master/COPYRIGHT). |
| Ghostscript | PDF processing and text fallback | Artifex Software, Inc. and other contributors; GPL Ghostscript is under [AGPL-3.0](https://github.com/ArtifexSoftware/ghostpdl/blob/master/LICENSE), with separate terms for certain included files and commercial licensing options |
| ImageMagick | Image and PDF processing | ImageMagick Studio LLC and contributors; [ImageMagick License](https://imagemagick.org/license/) |
| Imagick | PHP extension for ImageMagick, installed from PECL | Maintainers Dan Ackroyd and Jakub Zelenka; [PHP License 3.01](https://github.com/Imagick/imagick/blob/master/LICENSE) |
| qpdf | PDF linearization | Copyright 2005-2021 Jay Berkenbilt and 2022-present Jay Berkenbilt and Manfred Holger; [Apache License 2.0](https://github.com/qpdf/qpdf/blob/main/LICENSE.txt) |
| Poppler | PDF text extraction | The Poppler Developers; derived from Xpdf by Derek Noonburg; GPL-2.0-or-later; [source and notices](https://gitlab.freedesktop.org/poppler/poppler) |
| librsvg | SVG rendering (`rsvg-convert`) | GNOME Project and contributors; LGPL-2.1-or-later; [source and notices](https://gitlab.gnome.org/GNOME/librsvg) |
| TeX Live / TinyTeX | PDF/LaTeX publishing | TeX Users Group and the respective package authors; the distribution contains many packages under different licenses. Keep the notices for the exact TeX Live and package set. |
| msmtp | SMTP delivery helper | Copyright Martin Lambers and contributors; [GPL-3.0-or-later](https://github.com/marlam/msmtp) |
| MySQL Community Server | Database | Oracle and MySQL contributors; MySQL Community Server is distributed under [GPL version 2](https://www.mysql.com/about/legal/licensing/). |

The following R packages support document generation and charts. The first
four are used directly; the remaining packages are dependencies identified
through two levels of package requirements. Version numbers may differ in a
particular release. The R project and its base packages are credited in the
R entry above.

| Package | Version | Authors / copyright attribution | Declared license |
| --- | --- | --- | --- |
| rmarkdown | 2.30 | JJ Allaire; Yihui Xie; Christophe Dervieux; Jonathan McPherson; Javier Luraschi; Kevin Ushey; Aron Atkins; Hadley Wickham; Joe Cheng; Winston Chang; Richard Iannone | GPL-3 |
| knitr | 1.51 | Yihui Xie and contributors | GPL |
| tinytex | 0.58 | Yihui Xie and contributors | MIT + file LICENSE |
| ggplot2 | 4.0.2 | Hadley Wickham; Winston Chang; Lionel Henry; Thomas Lin Pedersen; Kohske Takahashi; Claus Wilke; Kara Woo; Hiroaki Yutani; Dewey Dunnington; Teun van den Brand | MIT + file LICENSE |

The following supporting packages are dependencies of the packages listed
above:

| Package | Version | Authors / copyright attribution | Declared license |
| --- | --- | --- | --- |
| base64enc | 0.1-6 | Simon Urbanek | GPL-2 or GPL-3 |
| bslib | 0.10.0 | Carson Sievert; Joe Cheng; Garrick Aden-Buie; Posit Software, PBC; Twitter, Inc.; Javi Aguilar; Thomas Park; PayPal | MIT + file LICENSE |
| cachem | 1.1.0 | Winston Chang; Posit Software, PBC | MIT + file LICENSE |
| cli | 3.6.5 | Gábor Csárdi; Posit Software, PBC | MIT + file LICENSE |
| cpp11 | 0.5.3 | Davis Vaughan; Jim Hester; Romain François; Posit Software, PBC | MIT + file LICENSE |
| digest | 0.6.39 | Dirk Eddelbuettel | GPL (>= 2) |
| evaluate | 1.0.5 | Hadley Wickham; Yihui Xie; Posit Software, PBC | MIT + file LICENSE |
| farver | 2.1.2 | Thomas Lin Pedersen; Berendea Nicolae; Romain François; Posit, PBC | MIT + file LICENSE |
| fastmap | 1.2.0 | Winston Chang; Posit Software, PBC; Tessil | MIT + file LICENSE |
| fontawesome | 0.5.3 | Richard Iannone; Dave Gandy; Posit Software, PBC | MIT + file LICENSE |
| glue | 1.8.0 | Jim Hester; Jennifer Bryan; Posit Software, PBC | MIT + file LICENSE |
| gtable | 0.3.6 | Hadley Wickham; Thomas Lin Pedersen; Posit Software, PBC | MIT + file LICENSE |
| highr | 0.11 | Yihui Xie; Yixuan Qiu | GPL |
| htmltools | 0.5.9 | Joe Cheng; Carson Sievert; Barret Schloerke; Winston Chang; Yihui Xie; Jeff Allen; Posit Software, PBC | GPL (>= 2) |
| isoband | 0.3.0 | Hadley Wickham; Claus O. Wilke; Thomas Lin Pedersen; Posit, PBC | MIT + file LICENSE |
| jquerylib | 0.1.4 | Carson Sievert; Joe Cheng; RStudio; jQuery Foundation; jQuery contributors | MIT + file LICENSE |
| jsonlite | 2.0.0 | Jeroen Ooms; Lloyd Hilaiel | MIT + file LICENSE |
| labeling | 0.4.3 | Justin Talbot | MIT + file LICENSE; Unlimited |
| lifecycle | 1.0.5 | Lionel Henry; Hadley Wickham; Posit Software, PBC | MIT + file LICENSE |
| memoise | 2.0.1 | Hadley Wickham; Jim Hester; Winston Chang; Kirill Müller; Daniel Cook | MIT + file LICENSE |
| mime | 0.13 | Yihui Xie | GPL |
| R6 | 2.6.1 | Winston Chang; Posit Software, PBC | MIT + file LICENSE |
| RColorBrewer | 1.1-3 | Erich Neuwirth | Apache License 2.0 |
| rlang | 1.1.7 | Lionel Henry; Hadley Wickham; mikefc; Yann Collet; Posit, PBC | MIT + file LICENSE |
| S7 | 0.2.1 | Object-Oriented Programming Working Group; Davis Vaughan; Jim Hester; Tomasz Kalinowski; Will Landau; Michael Lawrence; Martin Maechler; Luke Tierney; Hadley Wickham | MIT + file LICENSE |
| sass | 0.4.10 | Joe Cheng; Timothy Mastny; Richard Iannone; Barret Schloerke; Carson Sievert; RStudio; Sass Open Source Foundation; Marcel Greter; Michael Mifsud; Hampton Catlin; Natalie Weizenbaum; Chris Eppstein; Joseph Adams; Nemanja Trifunovic | MIT + file LICENSE |
| scales | 1.4.0 | Hadley Wickham; Thomas Lin Pedersen; Dana Seidel; Posit Software, PBC | MIT + file LICENSE |
| vctrs | 0.7.1 | Hadley Wickham; Lionel Henry; Davis Vaughan; data.table team; Posit Software, PBC | MIT + file LICENSE |
| viridisLite | 0.4.3 | Simon Garnier; Noam Ross; Bob Rudis; Marco Sciaini; Antônio Pedro Camargo; Cédric Scherer | MIT + file LICENSE |
| withr | 3.0.2 | Jim Hester; Lionel Henry; Kirill Müller; Kevin Ushey; Hadley Wickham; Winston Chang; Posit Software, PBC | MIT + file LICENSE |
| xfun | 0.56 | Yihui Xie | MIT + file LICENSE |
| yaml | 2.3.12 | Hadley Wickham; Jeremy Stephens; Kirill Simonov | BSD 3-Clause + file LICENSE |

The following TeX packages are used for document publishing. The attributions
and license terms shown are from CTAN package records. `nameref` is provided
by `hyperref`; package versions may vary with the TeX Live distribution.

| TeX package | Copyright / author attribution | License in CTAN metadata |
| --- | --- | --- |
| [accsupp](https://ctan.org/pkg/accsupp) | Heiko Oberdiek; Oberdiek Package Support Group | LPPL 1.3c |
| [adjustbox](https://ctan.org/pkg/adjustbox) | Martin Scharrer | LPPL 1.3 |
| [amsfonts](https://ctan.org/pkg/amsfonts) | American Mathematical Society (`ams`, CTAN author record) | OFL |
| [caption](https://ctan.org/pkg/caption) | Axel Sommerfeldt | LPPL 1.3 |
| [collectbox](https://ctan.org/pkg/collectbox) | Martin Scharrer | LPPL 1.3 |
| [colortbl](https://ctan.org/pkg/colortbl) | David Carlisle | LPPL 1.3 |
| [ctablestack](https://ctan.org/pkg/ctablestack) | David Carlisle; Joseph Wright | LPPL 1.3 |
| [csquotes](https://ctan.org/pkg/csquotes) | Joseph Wright; Philipp Lehman | LPPL 1.3c |
| [etoolbox](https://ctan.org/pkg/etoolbox) | Joseph Wright; Philipp Lehman | LPPL 1.3c |
| [fontawesome5](https://ctan.org/pkg/fontawesome5) | Marcel Krüger | LPPL 1.3c; OFL |
| [fontspec](https://ctan.org/pkg/fontspec) | Khaled Hosny; Will Robertson; LaTeX Project | LPPL 1.3c |
| [footnotebackref](https://ctan.org/pkg/footnotebackref) | Holger Lange | LPPL 1.3 |
| [koma-script](https://ctan.org/pkg/koma-script) | Markus Kohm | LPPL 1.3c |
| [listings](https://ctan.org/pkg/listings) | Carsten Heinz; Brooks Moses; Jobst Hoffmann | LPPL 1.3c |
| [lettrine](https://ctan.org/pkg/lettrine) | Daniel Flipo | LPPL 1.3c |
| [luatexbase](https://ctan.org/pkg/luatexbase) | Manuel Pégourié-Gonnard; David Carlisle; Joseph Wright; Élie Roux | LPPL 1.3 |
| [ly1](https://ctan.org/pkg/ly1) | David Carlisle | LPPL 1 |
| [mdframed](https://ctan.org/pkg/mdframed) | Marco Daniel | LPPL 1.3c |
| [nameref](https://ctan.org/pkg/hyperref) (provided by hyperref) | Sebastian Rahtz; Heiko Oberdiek; Oberdiek Package Support Group; LaTeX3 Project | LPPL 1.3 |
| [needspace](https://ctan.org/pkg/needspace) | Peter Wilson; Will Robertson; LaTeX Project | LPPL 1.3c |
| [newunicodechar](https://ctan.org/pkg/newunicodechar) | Enrico Gregorio | LPPL 1.3c |
| [selnolig](https://ctan.org/pkg/selnolig) | Mico Loretan | LPPL 1.3 |
| [setspace](https://ctan.org/pkg/setspace) | Geoffrey Tobin; David Carlisle; CTAN author records `fairbairns` and `harris-e` | LPPL 1.3 |
| [sourcecodepro](https://ctan.org/pkg/sourcecodepro) | Silke Hofstra | LPPL 1.3; OFL |
| [sourcesans](https://ctan.org/pkg/sourcesans) | Silke Hofstra | OFL; LPPL 1.3 |
| [titling](https://ctan.org/pkg/titling) | Peter R. Wilson | LPPL 1.3c |
| [tocloft](https://ctan.org/pkg/tocloft) | Will Robertson; LaTeX Project; Peter R. Wilson | LPPL 1.3c |
| [wrapfig](https://ctan.org/pkg/wrapfig) | Donald Arseneau | LPPL |
| [xpatch](https://ctan.org/pkg/xpatch) | Enrico Gregorio | LPPL 1.3 |
| [zref](https://ctan.org/pkg/zref) | LaTeX Project; Heiko Oberdiek; Oberdiek Package Support Group | LPPL 1.3c |

## Version and distribution notes

Some Font Awesome assets are loaded through an unversioned kit, and Google
Fonts assets may be updated by their provider. Server packages, CRAN packages,
and TeX packages may also vary between releases. For a specific distribution,
verify the versions and notices for the assets and packages it actually uses.

This list covers identified application libraries, selected supporting
dependencies, typefaces, and publishing tools. It does not enumerate every
operating-system dependency or every library that may be embedded in a
generated document.

## MIT License

The following permission and warranty notice applies to the MIT-licensed
components identified above, together with their respective copyright notices:

> Permission is hereby granted, free of charge, to any person obtaining a copy
> of this software and associated documentation files (the "Software"), to deal
> in the Software without restriction, including without limitation the rights
> to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
> copies of the Software, and to permit persons to whom the Software is
> furnished to do so, subject to the following conditions:
>
> The above copyright notice and this permission notice shall be included in all
> copies or substantial portions of the Software.
>
> THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
> IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
> FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
> AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
> LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
> OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
> SOFTWARE.
