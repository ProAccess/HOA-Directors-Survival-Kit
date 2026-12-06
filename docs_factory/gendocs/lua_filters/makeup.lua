-- Facelift filter: lightweight styling hints for paragraphs (alignment, size, weight, style, font, color)
-- Syntax: prefix a paragraph or header with a marker, e.g.:
--   {style align=center size=1.2em weight=bold style=italic font="Georgia" color="#333"}
-- Markers are stripped; remaining content keeps inline markdown formatting.
-- HTML: inline styles on a Div wrapper. LaTeX: environments/macros. DOCX: OpenXML paragraph/run.
local stringify =
    (require "pandoc.utils").stringify

local markdown_style_catalog
local sandwich_used = false
local dropcap_html_used = false
local dropcap_latex_used = false
local dropcap_html_fonts = {}

local dropcap_fonts = {
    sans = {family = 'Poppins', directory = 'Poppins', prefix = 'Poppins', pdf_prefix = 'poppins', variants = true},
    serif = {family = 'Tinos', directory = 'Tinos', prefix = 'Tinos', pdf_prefix = 'tinos', variants = true},
    decor = {family = 'Mea Culpa', directory = 'MeaCulpa', prefix = 'MeaCulpa', pdf_prefix = 'meaculpa'}
}
local dropcap_font_aliases = {
    sans = 'sans', poppins = 'sans',
    serif = 'serif', tinos = 'serif',
    decor = 'decor', meaculpa = 'decor', ['mea culpa'] = 'decor'
}

local function dropcap_font_css()
    local directory = PANDOC_SCRIPT_FILE:match('^(.*)/[^/]+$') or '.'
    local variants = {
        {'Regular', 'normal', 'normal'}, {'Bold', 'bold', 'normal'}
    }
    local rules = {}
    for _, name in ipairs({'sans', 'serif', 'decor'}) do
        if dropcap_html_fonts[name] then
            local font = dropcap_fonts[name]
            for index, variant in ipairs(variants) do
                if index == 1 or font.variants then
                    local path = directory .. '/../../../docker/fonts/' .. font.directory .. '/' ..
                        font.prefix .. '-' .. variant[1] .. '.ttf'
                    local file, openError = io.open(path, 'rb')
                    if not file then
                        error('HOA_MARKDOWN_STYLE_ERROR: Cannot read drop-cap font: ' .. tostring(openError), 0)
                    end
                    local bytes, readError = file:read('*a')
                    local closed, closeError = file:close()
                    if not bytes or not closed then
                        error('HOA_MARKDOWN_STYLE_ERROR: Cannot read drop-cap font: ' ..
                            tostring(readError or closeError), 0)
                    end
                    local ok, encoded = pcall(pandoc.pipe, 'base64', {}, bytes)
                    if not ok then
                        error('HOA_MARKDOWN_STYLE_ERROR: Cannot encode drop-cap font: ' .. tostring(encoded), 0)
                    end
                    table.insert(rules, string.format(
                        '@font-face { font-family: "HOA Drop Cap %s"; font-style: %s; font-weight: %s; src: url(data:font/ttf;base64,%s) format("truetype"); }',
                        font.family, variant[3], variant[2], encoded:gsub('%s', '')))
                end
            end
        end
    end
    return table.concat(rules, '\n')
end

local function sandwich_definition()
    if markdown_style_catalog then
        return markdown_style_catalog
    end
    local directory = PANDOC_SCRIPT_FILE:match('^(.*)/[^/]+$') or '.'
    local path = directory .. '/makeup_styles/markdown_styles.json'
    local file, openError = io.open(path, 'r')
    if not file then
        error('HOA_MARKDOWN_STYLE_ERROR: Cannot read style catalog: ' .. tostring(openError), 0)
    end
    local content, readError = file:read('*a')
    local closed, closeError = file:close()
    if not content or not closed then
        error('HOA_MARKDOWN_STYLE_ERROR: Cannot read style catalog: ' .. tostring(readError or closeError), 0)
    end
    -- JSON is a subset of YAML, which is available in every supported Pandoc Lua runtime.
    local ok, document = pcall(pandoc.read, '---\n' .. content .. '\n---\n', 'markdown')
    local style = ok and document.meta.sandwich or nil
    if type(style) ~= 'table' or not style.word_style then
        error('HOA_MARKDOWN_STYLE_ERROR: Invalid sandwich style definition.', 0)
    end
    local definition = {word_style = stringify(style.word_style), directory = directory}
    if not definition.word_style:match('^[%w_%-]+$') then
        error('HOA_MARKDOWN_STYLE_ERROR: Invalid Word paragraph style name.', 0)
    end
    for _, key in ipairs({'border_em', 'pdf_margin_em', 'html_padding_em',
                           'word_top_padding_em', 'word_bottom_padding_em'}) do
        local value = style[key] and tonumber(stringify(style[key]))
        if not value or value <= 0 or value > 1 then
            error('HOA_MARKDOWN_STYLE_ERROR: Invalid sandwich setting ' .. key .. '.', 0)
        end
        definition[key] = value
    end
    markdown_style_catalog = definition
    return definition
end

local DEFAULT_FONT_PT = 11 -- matches rmarkdown default body size
-- Palette table must be declared before debug helpers so the upvalue is valid
local accent_palette = {}
local palette_loaded = false
-- Logging: default on to honor app-level debugging; disable by setting FACELIFT_DEBUG=0
local debug_env =
    os.getenv('FACELIFT_DEBUG')
local DEBUG = (debug_env ~= nil and
                  debug_env ~= '' and
                  debug_env ~= '0')

local function debug_log(...)
    if not DEBUG then
        return
    end
    local parts = {}
    for i = 1, select('#', ...) do
        parts[#parts + 1] =
            tostring(select(i, ...))
    end
    io.stderr:write(
        '[makeup] ' ..
            table.concat(parts, ' ') ..
            '\n')
end

local function debug_palette(label)
    if not DEBUG then
        return
    end
    debug_log(label, 'accent',
        accent_palette.accent or
            'nil', 'dark',
        accent_palette['accent-dark'] or
            'nil', 'light',
        accent_palette['accent-light'] or
            'nil', 'medium',
        accent_palette['accent-medium'] or
            'nil')
end
-- Default palette aligns to the green docx palette (dk2/accent3 stack)
local DEFAULT_PALETTE =
    {['accent-darkest']='#294d17',
        ['accent-darker']='#448026',
        ['accent-dark']='#5fb336',
        ['accent-medium']='#6dcc3d',
        ['accent']='#5cac34',
        ['accent-light']='#99e673',
        ['accent-lighter']='#d2f2c2',
        ['accent-lightest']='#eeffe6'}

local function reset_accent_palette()
    for k, v in pairs(
        DEFAULT_PALETTE) do
        accent_palette[k] = v
    end
end

reset_accent_palette()

local function trim(s)
    return (s:gsub('^%s+', '')
        :gsub('%s+$', ''))
end

-- Convert offsets (allow signed values). Must be declared before any use.
local function offset_to_pt(len)
    if not len then
        return nil
    end
    local num, unit =
        len:match(
            '^([%-]?%d+%.?%d*)([a-zA-Z]+)$')
    if not num then
        return nil
    end
    local n = tonumber(num)
    unit = unit:lower()
    if unit == 'px' then
        return n * 0.75
    elseif unit == 'pt' then
        return n
    elseif unit == 'in' then
        return n * 72.0
    elseif unit == 'cm' then
        return n * 28.3465
    elseif unit == 'mm' then
        return n * 2.83465
    else
        return nil
    end
    -- close offset_to_pt
end

local function parse_style(str)
    local out = {}
    local cleaned = trim(str):gsub('“', '"'):gsub('”', '"'):gsub('‘', "'"):gsub('’', "'")
    cleaned = cleaned:gsub(
        '^[#.][%w_-]+%s*', '')
    cleaned = cleaned:gsub(
        '%s+[#.][%w_-]+', '')
    for k, v in cleaned:gmatch(
        '([%w_.-]+)%s*=%s*"([^"]-)"') do
        out[k] = trim(v)
    end
    for k, v in cleaned:gmatch(
        "([%w_.-]+)%s*=%s*'([^']-)'") do
        out[k] = trim(v)
    end
    -- Allow signed unquoted numeric/unit values (e.g., offset=-15pt)
    for k, v in cleaned:gmatch(
        '([%w_.-]+)%s*=%s*([-+]?%d[^%s};]*)') do
        if not out[k] then
            out[k] = trim(v)
        end
    end
    for k, v in cleaned:gmatch(
        '([%w_.-]+)%s*=%s*([%w%._#%%-]+)') do
        if not out[k] then
            out[k] = trim(v)
        end
    end
    return out
end

local function normalize_color_hex(
    color)
    if not color then
        return nil
    end
    local hex = color:gsub('#', '')
        :gsub('%s+', '')
    if not hex:match('^[%x]+$') then
        return nil
    end
    if #hex == 3 then
        hex =
            hex:sub(1, 1):rep(2) ..
                hex:sub(2, 2)
                    :rep(2) ..
                hex:sub(3, 3)
                    :rep(2)
    elseif #hex ~= 6 then
        return nil
    end
    return hex:upper()
end

local function normalize_hex_with_hash(
    val)
    if not val then
        return nil
    end
    local hex =
        normalize_color_hex(val)
    if not hex then
        return nil
    end
    return '#' .. hex
end

local function merge_palette_values(
    values)
    if not values then
        return 0
    end
    local mapped = 0
    for k, _ in pairs(
        accent_palette) do
        local v = values[k]
        if v ~= nil then
            local norm =
                normalize_hex_with_hash(
                    stringify(v))
            if norm then
                accent_palette[k] =
                    norm
                mapped = mapped + 1
            end
        end
    end
    if values.accent and
        accent_palette.accent ==
        DEFAULT_PALETTE.accent then
        local norm =
            normalize_hex_with_hash(
                stringify(
                    values.accent))
        if norm then
            accent_palette.accent =
                norm
            mapped = mapped + 1
        end
    end
    return mapped
end

local function load_palette_from_meta(
    meta)
    palette_loaded = true
    reset_accent_palette()
    if not meta then
        debug_log(
            'palette: no meta; using defaults')
        return
    end
    local function meta_to_plain(
        val)
        if type(val) ~= 'table' then
            return val
        end
        if val.t == 'MetaMap' then
            local out = {}
            for k, v in pairs(val) do
                out[k] =
                    meta_to_plain(v)
            end
            return out
        elseif val.t == 'MetaList' then
            return stringify(val)
        elseif val.t and
            val.t:match('^Meta') then
            return stringify(val)
        end
        return val
    end

    -- Prefer nested accent_palette map if provided
    local pal =
        meta.accent_palette and
            meta_to_plain(
                meta.accent_palette) or
            nil
    if pal and type(pal) == 'table' then
        merge_palette_values(pal)
    end

    -- Fallback: top-level palette keys in YAML
    for k, _ in pairs(
        DEFAULT_PALETTE) do
        local mv = meta[k]
        if mv then
            local norm =
                normalize_hex_with_hash(
                    stringify(mv))
            if norm then
                accent_palette[k] =
                    norm
            end
        end
    end

    -- Fallback accent base
    local accent_val =
        meta.accent_color or
            meta.accent or
            meta.accentColor
    if accent_val then
        local norm =
            normalize_hex_with_hash(
                stringify(
                    accent_val))
        if norm then
            accent_palette.accent =
                norm
        end
    end

    debug_log('palette: loaded',
        'accent',
        accent_palette.accent or
            'nil', 'dark',
        accent_palette['accent-dark'] or
            'nil', 'light',
        accent_palette['accent-light'] or
            'nil')
end

local function resolve_color(val)
    if not val then
        return nil
    end
    if accent_palette[val] then
        local resolved =
            accent_palette[val]
        debug_log(
            'resolve_color accent key',
            val, '->', resolved)
        return resolved
    end
    local norm =
        normalize_hex_with_hash(val)
    if norm then
        debug_log(
            'resolve_color norm',
            val, '->', norm)
        return norm
    end
    debug_log(
        'resolve_color passthrough',
        val)
    return val
end

local function strip_style_braces_text(
    txt)
    if not txt then
        return txt, false
    end
    local removed = false
    local cleaned =
        txt:gsub('%b{}',
            function(m)
                if m:match('style') then
                    removed = true
                    return ''
                end
                return m
            end)
    return cleaned, removed
end

local function lineheight_factor(
    spec)
    if not spec or
        not spec.lineheight then
        return 1.0
    end
    local pct =
        spec.lineheight:match(
            '^(%d+%.?%d*)%%$')
    local factor = pct and
                       (tonumber(
            pct) / 100) or
                       tonumber(
            spec.lineheight)
    if not factor or factor <= 0 then
        return 1.0
    end
    return factor
end

-- Approximate font size in pt from a size string
local function size_to_pt(sizeStr)
    if not sizeStr then
        return DEFAULT_FONT_PT
    end
    local percent =
        sizeStr:match(
            '^(%d+%.?%d*)%%$')
    if percent then
        return DEFAULT_FONT_PT *
                   (tonumber(
                percent) / 100)
    end
    local factor =
        tonumber(sizeStr)
    if factor then
        return DEFAULT_FONT_PT *
                   factor
    end
    local num, unit =
        sizeStr:match(
            '^(%d+%.?%d*)([a-zA-Z]+)$')
    if num and unit then
        local n = tonumber(num)
        local u = unit:lower()
        if u == 'pt' then
            return n
        end
        if u == 'em' then
            return
                DEFAULT_FONT_PT * n
        end
        if u == 'px' then
            return n * 0.75
        end
        if u == 'cm' then
            return n * 28.3465
        end
        if u == 'mm' then
            return n * 2.83465
        end
        if u == 'in' then
            return n * 72.0
        end
    end
    return DEFAULT_FONT_PT
end

local function effective_offset_scale(
    spec)
    spec = spec or {}
    local sizePt =
        size_to_pt(spec.size)
    local sizeScale =
        sizePt / DEFAULT_FONT_PT
    local lhScale =
        lineheight_factor(spec)
    return sizeScale * lhScale
end

local function format_specific_offset(
    spec)
    if not spec then
        return nil
    end
    if FORMAT:match('latex') or
        FORMAT:match('pdf') then
        return
            spec['pdf.offset'] or
                spec.offset
    elseif FORMAT:match('docx') then
        return
            spec['docx.offset'] or
                spec.offset
    elseif FORMAT:match('html') then
        return
            spec['html.offset'] or
                spec.offset
    else
        return spec.offset
    end
end

-- Format-specific lookup with fallback
local function format_specific(
    spec, key)
    if not spec then
        return nil
    end
    if FORMAT:match('latex') or
        FORMAT:match('pdf') then
        return
            spec['pdf.' .. key] or
                spec[key]
    elseif FORMAT:match('docx') then
        return
            spec['docx.' .. key] or
                spec[key]
    elseif FORMAT:match('html') then
        return
            spec['html.' .. key] or
                spec[key]
    else
        return spec[key]
    end
end

local function wrap_inline_latex(
    inlines, pre, post)
    local out = {pandoc.RawInline(
        'latex', pre)}
    for _, inline in
        ipairs(inlines) do
        table.insert(out, inline)
    end
    if post and #post > 0 then
        table.insert(out,
            pandoc.RawInline(
                'latex', post))
    end
    return out
end

local function raisebox_inline(
    inlines, offsetPt)
    if not offsetPt or offsetPt ==
        0 then
        return inlines
    end
    -- In TeX, positive lifts go up; user supplies negative to move up. Invert sign and scale to match HTML translateY.
    local lift = -offsetPt * 1.6 -- user negative -> raise up; scale to match HTML
    return wrap_inline_latex(
        inlines, string.format(
            '\\smash{\\raisebox{%+.3fpt}{\\strut ',
            lift), '}}')
end

local function latex_size_wrappers(
    sizeStr)
    if not sizeStr then
        return nil, nil
    end
    local map = {small='\\small ',
        normal='\\normalsize ',
        large='\\large ',
        larger='\\Large ',
        huge='\\huge '}
    if map[sizeStr] then
        return map[sizeStr], ''
    end
    local function mk(pt)
        local leading = pt * 1.2
        return string.format(
            '\\begingroup\\fontsize{%.2fpt}{%.2fpt}\\selectfont ',
            pt, leading),
            '\\endgroup'
    end
    local percent =
        sizeStr:match(
            '^(%d+%.?%d*)%%$')
    if percent then
        return mk(
            DEFAULT_FONT_PT *
                (tonumber(percent) /
                    100))
    end
    local factor =
        tonumber(sizeStr)
    if factor then
        return mk(
            DEFAULT_FONT_PT *
                factor)
    end
    local num, unit =
        sizeStr:match(
            '^(%d+%.?%d*)([a-zA-Z]+)$')
    if num and unit then
        local n = tonumber(num);
        local u = unit:lower()
        if u == 'pt' then
            return mk(n)
        end
        if u == 'em' then
            return mk(
                DEFAULT_FONT_PT * n)
        end
        if u == 'px' then
            return mk(n * 0.75)
        end
        if u == 'cm' then
            return mk(n * 28.3465)
        end
        if u == 'mm' then
            return mk(n * 2.83465)
        end
        if u == 'in' then
            return mk(n * 72.0)
        end
        local leading = n * 1.2
        return string.format(
            '\\begingroup\\fontsize{%s%s}{%.2f%s}\\selectfont ',
            num, unit, leading,
            unit), '\\endgroup'
    end
    return nil, nil
end

local function latex_lineheight_wrappers(
    lineheightStr)
    if not lineheightStr then
        return nil, nil
    end
    local factor
    local pct =
        lineheightStr:match(
            '^(%d+%.?%d*)%%$')
    if pct then
        factor = tonumber(pct) /
                     100
    else
        factor = tonumber(
            lineheightStr)
    end
    if not factor or factor <= 0 then
        return nil, nil
    end
    -- linespread multiplies the baseline skip; wrap locally
    local pre = string.format(
        '\\begingroup\\linespread{%.4f}\\selectfont ',
        factor)
    local post = '\\endgroup'
    return pre, post
end

local function to_half_points(
    sizeStr)
    if not sizeStr then
        return nil
    end
    local percent =
        sizeStr:match(
            '^(%d+%.?%d*)%%$')
    if percent then
        return math.floor(
            DEFAULT_FONT_PT *
                (tonumber(percent) /
                    100) * 2 + 0.5)
    end
    local factor =
        tonumber(sizeStr)
    if factor then
        return math.floor(
            DEFAULT_FONT_PT *
                factor * 2 + 0.5)
    end
    local num, unit =
        sizeStr:match(
            '^(%d+%.?%d*)([a-zA-Z]+)$')
    if num and unit then
        local n = tonumber(num)
        if unit == 'pt' then
            return
                math.floor(n * 2 +
                               0.5)
        end
        if unit == 'em' then
            return
                math.floor(
                    DEFAULT_FONT_PT *
                        n * 2 + 0.5)
        end
        if unit == 'px' then
            return
                math.floor((n *
                               0.75) *
                               2 +
                               0.5)
        end
    end
    return nil
end

local function escape_xml(text)
    return text:gsub('&', '&amp;')
        :gsub('<', '&lt;'):gsub(
            '>', '&gt;'):gsub('"',
            '&quot;'):gsub("'",
            '&apos;')
end

local function build_html_style(
    spec)
    local parts = {}
    if spec.color then
        spec.color =
            resolve_color(
                spec.color)
    end
    if spec.align then
        table.insert(parts,
            'text-align:' ..
                spec.align)
    end
    if spec.size then
        table.insert(parts,
            'font-size:' ..
                spec.size)
    end
    if spec.weight then
        table.insert(parts,
            'font-weight:' ..
                spec.weight)
    end
    if spec.style then
        table.insert(parts,
            'font-style:' ..
                spec.style)
    end
    if spec.font then
        table.insert(parts,
            'font-family:' ..
                spec.font)
    end
    if spec.color then
        table.insert(parts,
            'color:' .. spec.color)
    end
    if spec.lineheight then
        table.insert(parts,
            'line-height:' ..
                spec.lineheight)
    end
    local offsetPt =
        offset_to_pt(
            format_specific_offset(
                spec))
    if offsetPt then
        local scale =
            effective_offset_scale(
                spec)
        table.insert(parts,
            string.format(
                'transform:translateY(%.3fpt)',
                offsetPt * scale))
    end
    return table.concat(parts, ';')
end

local function docx_line_spacing(
    spec, beforeTwips, afterTwips)
    -- Returns spacing fragment for w:pPr if lineheight and/or before/after are provided
    local attrs = {}
    local lhVal =
        format_specific(spec,
            'lineheight')
    if lhVal then
        local factor
        local pct =
            lhVal:match(
                '^(%d+%.?%d*)%%$')
        if pct then
            factor =
                tonumber(pct) / 100
        else
            factor =
                tonumber(lhVal)
        end
        if factor and factor > 0 then
            local lineTwips =
                math.floor(
                    DEFAULT_FONT_PT *
                        factor * 20 +
                        0.5)
            if lineTwips < 120 then
                lineTwips = 120
            end -- avoid collapsing
            table.insert(attrs,
                string.format(
                    'w:line="%d"',
                    lineTwips))
            table.insert(attrs,
                'w:lineRule="auto"')
        end
    end

    if beforeTwips ~= nil then
        table.insert(attrs,
            string.format(
                'w:before="%d"',
                beforeTwips))
        table.insert(attrs,
            'w:beforeAutospacing="0"')
    end
    if afterTwips ~= nil then
        table.insert(attrs,
            string.format(
                'w:after="%d"',
                afterTwips))
        table.insert(attrs,
            'w:afterAutospacing="0"')
    end

    if #attrs == 0 then
        return nil
    end
    return '<w:spacing ' ..
               table.concat(attrs,
            ' ') .. '/>'
end

local function style_marker_text(inlines)
    local parts = {}
    for _, inline in ipairs(inlines) do
        if inline.t == 'Code' or inline.t == 'Math' or inline.t == 'RawInline' or inline.t == 'Note' then
            parts[#parts + 1] = '\0'
        elseif inline.t == 'Quoted' then
            parts[#parts + 1] = stringify(inline)
        elseif inline.content then
            parts[#parts + 1] = style_marker_text(inline.content)
        else
            parts[#parts + 1] = stringify(inline)
        end
    end
    return table.concat(parts)
end

local function strip_markers_from_inlines(
    inlines, markers)
    local out = {}
    local buffering = false
    local buffer = {}
    local bufferText = ''

    local function flush_buffer(
        keep)
        if keep and #buffer > 0 then
            for _, itm in ipairs(
                buffer) do
                table.insert(out,
                    itm)
            end
        end
        buffering = false
        buffer = {}
        bufferText = ''
    end

    local function inline_text(itm)
        if itm.t == 'Str' then
            return itm.text or ''
        end
        if itm.t == 'Space' then
            return ' '
        end
        if itm.t == 'SoftBreak' or
            itm.t == 'LineBreak' then
            return '\n'
        end
        if itm.t == 'Code' then
            return itm.text or ''
        end
        if itm.t == 'Emph' or itm.t ==
            'Strong' then
            local parts = {}
            for _, c in ipairs(
                itm.content or
                    itm.c or {}) do
                table.insert(parts,
                    inline_text(c))
            end
            return
                table.concat(parts)
        end
        return ''
    end

    local function maybe_start_buffer(
        itm)
        local txt =
            inline_text(itm)
        if txt:find('{', 1, true) then
            buffering = true
            -- Preserve any prefix before the first '{'
            local startPos =
                txt:find('{', 1,
                    true)
            if startPos and
                startPos > 1 then
                table.insert(out,
                    pandoc.Str(
                        txt:sub(1,
                            startPos -
                                1)))
                bufferText =
                    bufferText ..
                        txt:sub(
                            startPos)
            else
                bufferText =
                    bufferText ..
                        txt
            end
            table.insert(buffer,
                itm)
            local endPos = txt:find('}', startPos, true)
            if endPos then
                local keep =
                    not bufferText:match(
                        'style')
                flush_buffer(keep)
                if not keep and endPos < #txt and itm.t == 'Str' then
                    table.insert(out, pandoc.Str(txt:sub(endPos + 1)))
                end
            end
            return true
        end
        return false
    end

    for _, inline in
        ipairs(inlines) do
        if inline.t == 'Code' or inline.t == 'Math' or inline.t == 'RawInline' or inline.t == 'Note' then
            if buffering then flush_buffer(true) end
            table.insert(out, inline)
        elseif buffering then
            bufferText =
                bufferText ..
                    inline_text(
                        inline)
            table.insert(buffer,
                inline)
            local endPos = inline_text(inline):find('}', 1, true)
            if endPos then
                local keep =
                    not bufferText:match(
                        'style')
                flush_buffer(keep)
                if not keep and inline.t == 'Str' and endPos < #inline.text then
                    table.insert(out, pandoc.Str(inline.text:sub(endPos + 1)))
                end
            end
        else
            if inline.t == 'Str' then
                -- If this token starts a brace, begin buffering
                if maybe_start_buffer(
                    inline) then
                    -- already handled buffering and possibly flushed
                else
                    local txt =
                        inline.text
                    -- strip any complete { ... } with style inside this token
                    txt =
                        txt:gsub(
                            '%b{}',
                            function(
                                m)
                                if m:match(
                                    'style') then
                                    return
                                        ''
                                end
                                return
                                    m
                            end)
                    if markers then
                        for _, m in
                            ipairs(
                                markers) do
                            txt =
                                txt:gsub(
                                    m,
                                    '')
                        end
                    end
                    if txt ~= '' then
                        table.insert(
                            out,
                            pandoc.Str(
                                txt))
                    end
                end
            elseif inline.content and inline.t ~= 'Image'
                and style_marker_text(inline.content):match('%{[^}]*style[^}]*%}') then
                inline.content = strip_markers_from_inlines(inline.content, markers)
                if #inline.content > 0 then table.insert(out, inline) end
            else
                -- Non-Str: still may start buffering (e.g., marker split oddly)
                if maybe_start_buffer(
                    inline) then
                    -- handled
                else
                    table.insert(
                        out, inline)
                end
            end
        end
    end

    -- If buffering at end and marker had no closing brace, keep buffer only if no style
    if buffering and bufferText ~=
        '' then
        local keep =
            not bufferText:match(
                'style')
        flush_buffer(keep)
    end

    return out
end

-- ==================== Formline helpers ====================

local function len_to_pt(len)
    if not len then
        return nil
    end
    local num, unit =
        len:match(
            '^(%d+%.?%d*)([a-zA-Z%%]+)$')
    if not num then
        return nil
    end
    local n = tonumber(num)
    unit = unit:lower()
    if unit == 'px' then
        return n * 0.75
    end
    if unit == 'pt' then
        return n
    end
    if unit == 'in' then
        return n * 72.0
    end
    if unit == 'cm' then
        return n * 28.3465
    end
    if unit == 'mm' then
        return n * 2.83465
    end
    if unit == '%' then
        return nil, n
    end -- percentage
    return nil
end

local function formline_spec_from_marker(
    markerStr, parentStyle)
    -- markerStr may include leading/trailing text; extract the first {formline ...}
    local body = markerStr:match(
        '{%s*formline[^}]*}') or
                     markerStr
    local cleaned =
        body:gsub(
            '^%s*{%s*formline', '')
            :gsub('%s*}%s*$', '')
    local spec = parse_style(
        cleaned)
    spec.width = spec.width or
                     '100%'
    spec.thickness =
        spec.thickness or
            spec.height or '1px'
    spec.color = spec.color or
                     '#000000'
    if parentStyle and
        parentStyle.lineheight and
        not spec.lineheight then
        spec.lineheight =
            parentStyle.lineheight
    end
    return spec
end

local function formline_html(spec,
    opts)
    opts = opts or {}
    spec.color = resolve_color(
        spec.color or '#000')
    local widthAttr =
        format_specific(spec,
            'width') or '100%'
    local stroke =
        spec.color or '#000'
    local thick =
        format_specific(spec,
            'thickness') or
            spec.height or '1px'
    local lh = lineheight_factor(
        spec)
    local marginEm =
        string.format('%.3fem',
            0.35 * lh)
    local minH = string.format(
        '%.3fem', 1.0 * lh)
    local offsetPt =
        offset_to_pt(
            format_specific_offset(
                spec))
    if offsetPt then
        local scale =
            effective_offset_scale(
                spec)
        offsetPt = offsetPt * scale
    end
    if not widthAttr:match('^%d+%.?%d*[a-zA-Z%%]+$')
        or not len_to_pt(widthAttr) and not widthAttr:match('^%d+%.?%d*%%$') then
        error("Invalid formline width '" .. widthAttr .. "': use one length such as width=50px or width=100%.", 0)
    end
    if not len_to_pt(thick) then
        error("Invalid formline thickness '" .. thick .. "': use a length such as thickness=1px.", 0)
    end
    local common = string.format(
        'width:%s;border-bottom:%s solid %s;min-height:%s;',
        widthAttr, thick, stroke, minH)
    if offsetPt then
        common = string.format('position:relative;top:%.3fpt;', offsetPt) .. common
    end
    if opts.inline then
        local html =
            string.format(
                '<span style="display:inline-block;%s margin:0 %s;vertical-align:middle;">&nbsp;</span>',
                common, marginEm)
        return pandoc.RawInline(
            'html', html)
    else
        local html =
            string.format(
                '<div style="display:block;%s margin:%s 0;">&nbsp;</div>',
                common, marginEm)
        return pandoc.RawInline(
            'html', html)
    end
end

local function formline_latex(spec,
    opts)
    opts = opts or {}
    local resolvedColor =
        resolve_color(spec.color) or
            '#000'
    local widthSpec =
        format_specific(spec,
            'width') or '100%'
    local thickSpec =
        format_specific(spec,
            'thickness') or
            spec.height or '1px'
    local color =
        normalize_color_hex(
            resolvedColor) or
            '000000'
    local lh = lineheight_factor(
        spec)
    local vspaceEm = 0.5 * lh -- expand breathing room to show lineheight effect
    local strutEm = 1.4 * lh -- taller strut scales with lineheight
    local offsetPt =
        offset_to_pt(
            format_specific_offset(
                spec))
    if offsetPt then
        offsetPt =
            offsetPt *
                effective_offset_scale(
                    spec)
    end

    -- Explicit percent and length handling (avoid over-wide rules)
    local widthTex
    local pctVal =
        widthSpec and
            widthSpec:match(
                '^%s*([0-9]+%.?[0-9]*)%%%s*$')
    if pctVal then
        local pct =
            tonumber(pctVal) or 100
        if pct > 100 then
            pct = 100
        end
        if pct < 1 then
            pct = pct / 100.0
        end -- allow e.g. 0.2%
        widthTex =
            string.format(
                '%.4f\\linewidth',
                pct / 100)
    else
        local ptWidth, pctWidth =
            len_to_pt(widthSpec)
        if pctWidth then
            widthTex =
                string.format(
                    '%.4f\\linewidth',
                    pctWidth / 100)
        elseif ptWidth then
            widthTex =
                string.format(
                    '%.3fpt',
                    ptWidth)
        else
            widthTex =
                '\\linewidth'
        end
    end

    local ptThick =
        len_to_pt(thickSpec) or 1.0
    local function inline_rule()
        local body =
            string.format(
                '\\rule{0pt}{%.3fem}\\makebox[%s][l]{\\textcolor[HTML]{%s}{\\rule[%s]{%s}{%.3fpt}}}\\rule{0pt}{%.3fem}',
                strutEm, widthTex,
                color, '0pt',
                widthTex, ptThick,
                strutEm)
        if offsetPt then
            local lift =
                -offsetPt * 1.6 -- user negative -> raise up; scale to match HTML
            return
                string.format(
                    '\\raisebox{%.3fpt}{%s}',
                    lift, body)
        end
        return body
    end
    local function block_rule()
        local body =
            string.format(
                '\\rule{0pt}{%.3fem}\\makebox[%s][l]{\\textcolor[HTML]{%s}{\\rule[%s]{%s}{%.3fpt}}}\\rule{0pt}{%.3fem}',
                strutEm, widthTex,
                color, '0pt',
                widthTex, ptThick,
                strutEm)
        if offsetPt then
            local lift =
                -offsetPt * 1.6 -- user negative -> raise up; scale to match HTML
            body =
                string.format(
                    '\\raisebox{%.3fpt}{%s}',
                    lift, body)
        end
        return string.format(
            '\\vspace{%.3fem}%s\\vspace{%.3fem}',
            vspaceEm, body,
            vspaceEm)
    end
    local rule = opts.inline and
                     inline_rule() or
                     block_rule()
    return pandoc.RawInline(
        'latex', rule)
end

local function formline_docx(spec,
    opts)
    opts = opts or {}
    spec.color = resolve_color(
        spec.color or '#000')
    local widthSpec =
        format_specific(spec,
            'width') or '100%'
    local thickSpec =
        format_specific(spec,
            'thickness') or
            spec.height or '1px'
    local color =
        normalize_color_hex(
            spec.color) or '000000'

    local ptWidth, pctWidth =
        len_to_pt(widthSpec)

    -- Inline run: monospace, underlined underscores, scaled by width
    local function run_for_width(
        pt, pct)
        local chars
        if pct then
            -- chars = math.floor((pct / 100) * 800 + 0.5) -- 800 chars for 100% (docx renders short)
            chars =
                math.floor((pct /
                               100) *
                               780 +
                               0.5) -- 780 chars for 100% (docx renders short)
        elseif pt then
            chars =
                math.floor(pt / 0.5 +
                               0.5) -- denser for pt
        else
            chars = 340
        end
        if chars < 5 then
            chars = 5
        end
        if chars > 1100 then
            chars = 1100
        end
        return string.rep('_',
            chars), chars
    end

    local runTxt, charCount =
        run_for_width(ptWidth,
            pctWidth)
    local hp = to_half_points(
        thickSpec) or nil
    local offsetPt =
        offset_to_pt(
            format_specific_offset(
                spec))
    if offsetPt then
        local scale =
            effective_offset_scale(
                spec)
        offsetPt = offsetPt * scale
    end
    local offsetHp =
        offsetPt and
            math.floor(
                (offsetPt * 2) +
                    0.5) or nil -- direct mapping; negative offset raises if Word treats negative as up

    local rPrParts = {}
    table.insert(rPrParts,
        '<w:rFonts w:ascii="Courier New" w:hAnsi="Courier New" w:cs="Courier New"/>')
    if hp then
        table.insert(rPrParts,
            string.format(
                '<w:sz w:val="%d"/><w:szCs w:val="%d"/>',
                hp, hp))
    end
    if offsetHp then
        table.insert(rPrParts,
            string.format(
                '<w:position w:val="%d"/>',
                offsetHp))
    end
    table.insert(rPrParts,
        string.format(
            '<w:color w:val="%s"/>',
            color))
    table.insert(rPrParts,
        '<w:u w:val="single"/>')
    local rPr = '<w:rPr>' ..
                    table.concat(
            rPrParts) .. '</w:rPr>'

    local xml
    if opts.inline then
        xml = string.format(
            '<w:r>%s<w:t xml:space="preserve">%s</w:t></w:r>',
            rPr, escape_xml(runTxt))
    else
        xml = table.concat(
            {'<w:br/>',
                string.format(
                    '<w:r>%s<w:t xml:space="preserve">%s</w:t></w:r>',
                    rPr,
                    escape_xml(
                        runTxt)),
                -- spacer to preserve baseline height
                '<w:r><w:t xml:space="preserve"> </w:t></w:r>',
                '<w:br/>'})
    end

    return pandoc.RawInline(
        'openxml', xml)
end

local function replace_formline_inlines(
    inlines, parentStyle, opts)
    local out = {}
    local changed = false
    opts = opts or {}

    local merged = {}
    local index = 1
    while index <= #inlines do
        local node = inlines[index]
        if node.t == 'Str' or node.t == 'Space' or node.t == 'SoftBreak' then
            local original, chunks = {}, {}
            while index <= #inlines do
                node = inlines[index]
                if node.t ~= 'Str' and node.t ~= 'Space' and node.t ~= 'SoftBreak' then break end
                original[#original + 1] = node
                chunks[#chunks + 1] = node.t == 'Str' and node.text
                    or (node.t == 'Space' and ' ' or '\n')
                index = index + 1
            end
            local text = table.concat(chunks)
            if text:find('{%s*formline[^}]*}') then
                merged[#merged + 1] = pandoc.Str(text)
            else
                for _, item in ipairs(original) do merged[#merged + 1] = item end
            end
        else
            merged[#merged + 1] = node
            index = index + 1
        end
    end

    local function emit_formline(
        spec)
        if FORMAT:match('html') then
            table.insert(out,
                formline_html(spec,
                    {inline=opts.inline}))
        elseif FORMAT:match('latex') or
            FORMAT:match('pdf') then
            table.insert(out,
                formline_latex(
                    spec,
                    {inline=opts.inline}))
        elseif FORMAT:match('docx') then
            table.insert(out,
                formline_docx(spec,
                    {inline=opts.inline}))
        else
            table.insert(out,
                pandoc.Str(
                    string.rep(
                        '—', 6)))
        end
    end

    for _, el in ipairs(merged) do
        if (el.t == 'Str' or el.t == 'RawInline')
            and not (el.text or ''):find('{%s*formline[^}]*}') then
            table.insert(out, el)
        elseif el.t == 'Str' or el.t ==
            'RawInline' then
            local text =
                el.text or el.c or
                    ''
            local pos = 1
            while true do
                local s, e =
                    text:find(
                        '%b{}', pos)
                if not s then
                    local tail =
                        text:sub(
                            pos)
                    if tail ~= '' then
                        table.insert(
                            out,
                            pandoc.Str(
                                tail))
                    end
                    break
                end

                -- text before the marker
                local prefix =
                    text:sub(pos,
                        s - 1)
                if prefix ~= '' then
                    table.insert(
                        out,
                        pandoc.Str(
                            prefix))
                end

                local body =
                    text:sub(s, e)
                local inner =
                    body:sub(2, -2)
                if inner:match(
                    '^%s*formline') then
                    local spec =
                        formline_spec_from_marker(
                            body,
                            parentStyle)
                    emit_formline(
                        spec)
                    changed = true
                else
                    table.insert(
                        out,
                        pandoc.Str(
                            body))
                end

                pos = e + 1
            end
        else
            table.insert(out, el)
        end
    end

    return out, changed
end

local function handle_formline_inline(
    el)
    -- Do not strip style markers for docx; downstream handlers need them to resolve colors

    local out, changed =
        replace_formline_inlines(
            {el}, nil,
            {inline=true})
    if changed then
        return out
    end
    return nil
end

local function style_publication_tables(doc)
    local default = doc.meta.table_font_size and stringify(doc.meta.table_font_size)
    local function size_points(value)
        local size = tonumber(value and value:match("^(%d+%.?%d*)pt$"))
        if not size or size < 8 or size > 24 then
            error("Table font size must be between 8pt and 24pt")
        end
        return size
    end
    if default then size_points(default) end
    local table_number = 0
    local function docx_table_size(tbl, points)
        local half_points = math.floor(points * 2 + 0.5)
        local size_xml = string.format('<w:sz w:val="%d"/><w:szCs w:val="%d"/>',
            half_points, half_points)
        local function size_runs(xml)
            return (xml:gsub("(<w:r[%s>].-)</w:r>", function(run)
                local properties = run:match("<w:rPr>(.-)</w:rPr>") or ""
                properties = properties:gsub("<w:sz[^>]*/>", ""):gsub("<w:szCs[^>]*/>", "")
                run = run:gsub("<w:rPr>.-</w:rPr>", ""):gsub("<w:rPr%s*/>", "")
                return (run:gsub("^(<w:r[^>]*>)", function(open)
                    return open .. "<w:rPr>" .. properties .. size_xml .. "</w:rPr>"
                end)) .. "</w:r>"
            end))
        end
        local inline_properties = {
            Strong = "<w:b/>", Emph = "<w:i/>",
            Strikeout = "<w:strike/>", Underline = '<w:u w:val="single"/>',
            Superscript = '<w:vertAlign w:val="superscript"/>',
            Subscript = '<w:vertAlign w:val="subscript"/>',
            SmallCaps = "<w:smallCaps/>"
        }
        local function inlines(items, inherited)
            local result = {}
            for _, inline in ipairs(items) do
                if inline.t == "Str" or inline.t == "Space" or inline.t == "Code" then
                    local text = inline.t == "Space" and " " or inline.text
                    local properties = size_xml .. (inherited or "")
                    if inline.t == "Code" then
                        properties = properties .. '<w:rFonts w:ascii="Courier New" w:hAnsi="Courier New"/>'
                    end
                    result[#result + 1] = pandoc.RawInline("openxml",
                        '<w:r><w:rPr>' .. properties ..
                        '</w:rPr><w:t xml:space="preserve">' .. escape_xml(text) .. '</w:t></w:r>')
                elseif inline.t == "RawInline" and inline.format == "openxml" then
                    inline.text = size_runs(inline.text)
                    result[#result + 1] = inline
                else
                    if inline.content and inline.t ~= "Image" then
                        inline.content = inlines(inline.content,
                            (inherited or "") .. (inline_properties[inline.t] or ""))
                    end
                    result[#result + 1] = inline
                end
            end
            return result
        end
        return pandoc.walk_block(tbl, {
            Plain = function(block) block.content = inlines(block.content); return block end,
            Para = function(block) block.content = inlines(block.content); return block end,
            Header = function(block) block.content = inlines(block.content); return block end,
            RawBlock = function(block)
                if block.format == "openxml" then
                    block.text = size_runs(block.text)
                    return block
                end
            end
        })
    end
    local function style_table(tbl, size, widths)
            if widths then
                local values, total = {}, 0
                for token in widths:gmatch("%S+") do
                    local value = tonumber(token)
                    if not value or value <= 0 then error("Table widths must be positive numbers") end
                    values[#values + 1] = value
                    total = total + value
                end
                if #values ~= #tbl.colspecs then error("Table widths must match the number of columns") end
                for index, value in ipairs(values) do
                    tbl.colspecs[index][2] = value / total
                end
            end
            if size then
                local points = size_points(size)
                if FORMAT:match("latex") then
                    return {
                        pandoc.RawBlock("latex", string.format(
                            "\\begingroup\\fontsize{%.2fpt}{%.2fpt}\\selectfont", points, points * 1.2)),
                        tbl,
                        pandoc.RawBlock("latex", "\\endgroup")
                    }
                elseif FORMAT:match("html") then
                    table_number = table_number + 1
                    local id = "facelift-table-" .. table_number
                    local selector = "#" .. id
                    local css = string.format(
                        '<style>%s table,%s th,%s td,%s code{font-size:%.2fpt!important}</style>',
                        selector, selector, selector, selector, points)
                    return {
                        pandoc.RawBlock("html", css),
                        pandoc.Div({tbl}, pandoc.Attr(id))
                    }
                elseif FORMAT:match("docx") then
                    return docx_table_size(tbl, points)
                end
            end
            return tbl
    end
    local function blocks(items, size, widths)
        local result = {}
        for _, block in ipairs(items) do
            if block.t == "Div" then
                local local_size = block.attributes["table-size"]
                local local_widths = block.attributes["table-widths"]
                -- Class-only fenced Divs avoid introducing brace expressions
                -- into templates processed by the customization engine.
                for _, class in ipairs(block.classes) do
                    local points, weights = class:match("^table%-(%d+pt)%-([%d%-]+)$")
                    local_size = local_size or points or class:match("^table%-(%d+pt)$")
                    weights = weights or class:match("^table%-widths%-([%d%-]+)$")
                    if weights then local_widths = local_widths or weights:gsub("%-", " ") end
                end
                block.content = blocks(block.content,
                    local_size or size,
                    local_widths or widths)
                result[#result + 1] = block
            elseif block.t == "Table" then
                local styled = style_table(block, size, widths)
                if styled.t then
                    result[#result + 1] = styled
                else
                    for _, item in ipairs(styled) do result[#result + 1] = item end
                end
            else
                result[#result + 1] = pandoc.walk_block(block, {
                    Table = function(tbl) return style_table(tbl, size, widths) end
                })
            end
        end
        return result
    end
    return blocks(doc.blocks, default, nil)
end

local function append_latex_header(doc, header)
    local items = pandoc.MetaList({})
    local existing = doc.meta['header-includes']
    if existing then
        if existing.t == 'MetaList' then
            for _, item in ipairs(existing) do items:insert(item) end
        else
            items:insert(existing)
        end
    end
    items:insert(pandoc.MetaBlocks({pandoc.RawBlock('latex', header)}))
    doc.meta['header-includes'] = items
end

function Pandoc(doc)
    -- Unconditional trace to confirm filter execution in logs
    io.stderr:write(
        '[makeup] run format=' ..
            tostring(FORMAT) ..
            '\n')
    debug_log(
        'makeup: entry FORMAT',
        tostring(FORMAT), 'DEBUG',
        tostring(DEBUG))
    if not palette_loaded then
        load_palette_from_meta(
            doc.meta)
        debug_palette(
            'makeup: palette after load')
    end

    -- For docx we must keep style markers intact so paragraph/header handlers can parse them for colors.
    -- They will strip markers after applying styles, so avoid pre-stripping here.

    doc.blocks = style_publication_tables(doc)
    if dropcap_html_used and FORMAT:match('html') then
        table.insert(doc.blocks, 1, pandoc.RawBlock('html', '<style>\n' .. dropcap_font_css() .. [[
.hoa-dropcap2 > p, .hoa-dropcap3 > p { display: flow-root; }
.hoa-dropcap2 > p::first-letter, .hoa-dropcap3 > p::first-letter {
  float: left;
  line-height: .8;
  margin-right: var(--hoa-dropcap-gap, .2em);
}
.hoa-dropcap-colored > p::first-letter { color: var(--hoa-dropcap-color); }
.hoa-dropcap-font > p::first-letter { font-family: var(--hoa-dropcap-font); }
.hoa-dropcap2 > p::first-letter { font-size: 2.7em; }
.hoa-dropcap3 > p::first-letter { font-size: 4.2em; }
@supports (initial-letter: 2) or (-webkit-initial-letter: 2) {
  .hoa-dropcap2 > p::first-letter, .hoa-dropcap3 > p::first-letter {
    float: none;
    font-size: inherit;
    line-height: inherit;
  }
  .hoa-dropcap2 > p::first-letter { -webkit-initial-letter: 2; initial-letter: 2; }
  .hoa-dropcap3 > p::first-letter { -webkit-initial-letter: 3; initial-letter: 3; }
}
@supports (-webkit-initial-letter: 2) {
  .hoa-dropcap-decor > p::first-letter {
    -webkit-initial-letter: normal;
    initial-letter: normal;
    float: left;
    line-height: .8;
    margin-top: .1em;
    margin-bottom: -.1em;
  }
  .hoa-dropcap2.hoa-dropcap-decor > p::first-letter { font-size: 2.7em; }
  .hoa-dropcap3.hoa-dropcap-decor > p::first-letter { font-size: 4.2em; }
}
</style>]]))
    end
    if sandwich_used and FORMAT:match('latex') then
        local definition = sandwich_definition()
        local path = definition.directory .. '/makeup_styles/sandwich/sandwich.tex'
        if path:find('[{}\r\n]') then
            error('HOA_MARKDOWN_STYLE_ERROR: The PDF style path contains unsupported characters.', 0)
        end
        local header = string.format(
            '\\def\\HOASandwichBorderEm{%.12f}\n\\def\\HOASandwichMarginEm{%.12f}\n\\input{\\detokenize{%s}}',
            definition.border_em, definition.pdf_margin_em, path)
        append_latex_header(doc, header)
    end
    if dropcap_latex_used and FORMAT:match('latex') then
        local directory = PANDOC_SCRIPT_FILE:match('^(.*)/[^/]+$') or '.'
        local path = directory .. '/makeup_styles/dropcap/dropcap.tex'
        if path:find('[{}%%#\\\r\n]') then
            error('HOA_MARKDOWN_STYLE_ERROR: The PDF drop-cap path contains unsupported characters.', 0)
        end
        append_latex_header(doc, '\\input{\\detokenize{' .. path .. '}}')
    end
    return doc
end

function Meta(meta)
    -- Load palette early so all handlers see the customized colors before rendering
    load_palette_from_meta(meta)
    debug_palette(
        'makeup: palette after Meta load')
    return meta
end

local function wrap_latex(inlines,
    spec)
    if spec.color then
        spec.color =
            resolve_color(
                spec.color)
    end
    local blocks, before, after =
        {}, {}, {}
    if spec.align == 'center' then
        table.insert(before,
            pandoc.RawBlock(
                'latex',
                '\n\\begin{center}'))
        table.insert(after,
            pandoc.RawBlock(
                'latex',
                '\n\\end{center}'))
    elseif spec.align == 'right' then
        table.insert(before,
            pandoc.RawBlock(
                'latex',
                '\n\\begin{flushright}'))
        table.insert(after,
            pandoc.RawBlock(
                'latex',
                '\n\\end{flushright}'))
    elseif spec.align == 'justify' then
        table.insert(before,
            pandoc.RawBlock(
                'latex',
                '\n\\begin{justify}'))
        table.insert(after,
            pandoc.RawBlock(
                'latex',
                '\n\\end{justify}'))
    end
    local applied =
        pandoc.Plain(inlines)
            .content
    local sizePre, sizePost =
        latex_size_wrappers(
            spec.size)
    if sizePre then
        applied =
            wrap_inline_latex(
                applied, sizePre,
                sizePost)
    end
    local lhPre, lhPost =
        latex_lineheight_wrappers(
            spec.lineheight)
    if lhPre then
        applied =
            wrap_inline_latex(
                applied, lhPre,
                lhPost)
    end
    local colorHex =
        normalize_color_hex(
            spec.color)
    if colorHex then
        applied =
            wrap_inline_latex(
                applied,
                '\\textcolor[HTML]{' ..
                    colorHex ..
                    '}{', '}')
    end
    if spec.weight == 'bold' then
        applied =
            wrap_inline_latex(
                applied,
                '\\textbf{', '}')
    end
    if spec.style == 'italic' then
        applied =
            wrap_inline_latex(
                applied,
                '\\textit{', '}')
    end
    local offsetPt =
        offset_to_pt(
            format_specific_offset(
                spec))
    if offsetPt then
        offsetPt =
            offsetPt *
                effective_offset_scale(
                    spec)
    end
    applied = raisebox_inline(
        applied, offsetPt)
    table.insert(blocks,
        pandoc.Para(applied))
    if #after > 0 then
        local all = {}
        for _, b in ipairs(before) do
            table.insert(all, b)
        end
        for _, b in ipairs(blocks) do
            table.insert(all, b)
        end
        for _, b in ipairs(after) do
            table.insert(all, b)
        end
        return all
    else
        return blocks
    end
end

local hoa_symbol_paragraph_id = 1500000000

local function contains_hoa_symbol_marker(inlines)
    for _, inline in ipairs(inlines) do
        if inline.t == 'RawInline' and inline.format == 'openxml'
            and inline.text:find('w:name="HOASym_', 1, true) then
            return true
        end
        if inline.content and inline.t ~= 'Image' and inline.t ~= 'Code'
            and contains_hoa_symbol_marker(inline.content) then
            return true
        end
    end
    return false
end

local function hoa_marker_hex(text)
    return (text:gsub('.', function(char)
        return string.format('%02X', char:byte())
    end))
end

local function wrap_docx(inlines,
    spec, markers, paragraphStyle, preserveInlines)
    if spec.color then
        spec.color =
            resolve_color(
                spec.color)
        debug_log(
            'docx wrap color',
            spec.color)
    end
    local alignMap =
        {center='center',
            right='right',
            justify='both',
            left='left'}
    local jc = alignMap[spec.align]

    local resolvedOffset =
        format_specific_offset(spec)
    local offsetPt =
        resolvedOffset and
            offset_to_pt(
                resolvedOffset) or
            nil
    if offsetPt then
        offsetPt =
            offsetPt *
                effective_offset_scale(
                    spec)
    end

    local beforeTwips, afterTwips =
        nil, nil

    -- Compute run-level offset first so we can reuse the magnitude for spacing fallbacks
    local offsetHp =
        offsetPt and
            math.floor(
                (-offsetPt * 2) +
                    0.5) or nil -- negative raises

    if offsetPt then
        if offsetPt < 0 then
            -- Raise: attempt to spend paragraph top spacing by forcing w:before=0 (max lift limited by style’s existing before)
            beforeTwips = 0
        elseif offsetPt > 0 then
            -- Lower: add before spacing to push the line down (larger scale for visibility)
            beforeTwips =
                math.floor(
                    offsetPt * 40 +
                        0.5)
        end
    end

    local spacing =
        docx_line_spacing(spec,
            beforeTwips, afterTwips)

    -- Fallback: if spacing is still nil but we computed a run offset, add before/after from offsetHp magnitude
    if (not spacing) and offsetHp and
        offsetHp ~= 0 then
        local tw =
            math.floor(
                math.abs(offsetHp) *
                    10 + 0.5) -- half-points to twips
        local fb, fa = nil, nil
        if offsetHp > 0 then
            fb = tw -- offsetHp>0 means raise; add before to lift relative to following content
        else
            fa = tw -- negative offsetHp lowers
        end
        spacing =
            docx_line_spacing(spec,
                fb, fa) or spacing
    end

    local rProps = {}
    local hp = to_half_points(
        spec.size)
    if spec.font then
        local f =
            escape_xml(spec.font)
        table.insert(rProps,
            string.format(
                '<w:rFonts w:ascii="%s" w:hAnsi="%s"/>',
                f, f))
    end
    if hp then
        table.insert(rProps,
            string.format(
                '<w:sz w:val="%d"/>',
                hp))
        table.insert(rProps,
            string.format(
                '<w:szCs w:val="%d"/>',
                hp))
    end
    if offsetHp then
        table.insert(rProps,
            string.format(
                '<w:position w:val="%d"/>',
                offsetHp))
    end
    local colorHex =
        normalize_color_hex(
            spec.color)
    if colorHex then
        table.insert(rProps,
            string.format(
                '<w:color w:val="%s"/>',
                colorHex))
    end
    if spec.weight == 'bold' then
        table.insert(rProps,
            '<w:b/>')
    end
    if spec.style == 'italic' then
        table.insert(rProps,
            '<w:i/>')
    end

    local pPrParts = {}
    if paragraphStyle then
        table.insert(pPrParts,
            '<w:pStyle w:val="' .. escape_xml(paragraphStyle) .. '"/>')
    end
    if jc then
        table.insert(pPrParts,
            string.format(
                '<w:jc w:val="%s"/>',
                jc))
    end
    if spacing then
        table.insert(pPrParts,
            spacing)
    end
    if paragraphStyle and colorHex then
        table.insert(pPrParts,
            '<w:rPr><w:color w:val="' .. colorHex .. '"/></w:rPr>')
    end
    local pPr = (#pPrParts > 0) and
                    ('<w:pPr>' ..
                        table.concat(
                pPrParts) ..
                        '</w:pPr>') or
                    ''
    local baseRPr =
        #rProps > 0 and
            ('<w:rPr>' ..
                table.concat(rProps) ..
                '</w:rPr>') or ''

    if paragraphStyle or preserveInlines or contains_hoa_symbol_marker(inlines) then
        hoa_symbol_paragraph_id = hoa_symbol_paragraph_id + 1
        if hoa_symbol_paragraph_id >= 2000000000 then
            error('Too many styled symbol paragraphs in one document.', 0)
        end
        local id = tostring(hoa_symbol_paragraph_id)
        local payload = hoa_marker_hex(pPr .. '|' .. baseRPr)
        local content = pandoc.List()
        content:insert(pandoc.RawInline('openxml',
            '<w:bookmarkStart w:id="' .. id .. '" w:name="HOAPara_' .. payload .. '"/>'))
        for _, inline in ipairs(inlines) do content:insert(inline) end
        content:insert(pandoc.RawInline('openxml', '<w:bookmarkEnd w:id="' .. id .. '"/>'))
        return pandoc.Para(content)
    end

    local function build_rpr(
        addBold, addItalic)
        if baseRPr == '' and
            not addBold and
            not addItalic then
            return ''
        end
        local props = {}
        if baseRPr ~= '' then
            table.insert(props,
                baseRPr:match(
                    '<w:rPr>(.*)</w:rPr>') or
                    '')
        end
        if addBold and
            not baseRPr:match(
                '<w:b') then
            table.insert(props,
                '<w:b/>')
        end
        if addItalic and
            not baseRPr:match(
                '<w:i') then
            table.insert(props,
                '<w:i/>')
        end
        return '<w:rPr>' ..
                   table.concat(
                props) ..
                   '</w:rPr>'
    end

    local function render_inlines(
        list, bold, italic)
        local pieces = {}
        for _, itm in ipairs(list) do
            if itm.t == 'Str' then
                local t = itm.text
                if t and #t > 0 then
                    local rpr =
                        build_rpr(
                            bold,
                            italic) or
                            ''
                    table.insert(
                        pieces,
                        string.format(
                            '<w:r>%s<w:t xml:space="preserve">%s</w:t></w:r>',
                            rpr or
                                '',
                            escape_xml(
                                t)))
                end
            elseif itm.t == 'Space' then
                local rpr =
                    build_rpr(bold,
                        italic) or
                        ''
                table.insert(
                    pieces,
                    string.format(
                        '<w:r>%s<w:t xml:space="preserve">%s</w:t></w:r>',
                        rpr or '',
                        ' '))
            elseif itm.t ==
                'SoftBreak' or
                itm.t ==
                'LineBreak' then
                table.insert(
                    pieces,
                    '<w:br/>')
            elseif itm.t == 'Emph' then
                table.insert(
                    pieces,
                    render_inlines(
                        itm.content or
                            itm.c or
                            {},
                        bold, true))
            elseif itm.t ==
                'Strong' then
                table.insert(
                    pieces,
                    render_inlines(
                        itm.content or
                            itm.c or
                            {},
                        true,
                        italic))
            elseif itm.t == 'Code' then
                local rpr =
                    build_rpr(bold,
                        italic) or
                        ''
                table.insert(
                    pieces,
                    string.format(
                        '<w:r>%s<w:t xml:space="preserve">%s</w:t></w:r>',
                        rpr or '',
                        escape_xml(
                            itm.text or
                                '')))
            elseif itm.t ==
                'RawInline' and
                itm.format and
                itm.format:match(
                    'openxml') then
                table.insert(
                    pieces,
                    itm.text or
                        itm.c or '')
            end
        end
        return table.concat(pieces)
    end

    local runXml =
        render_inlines(inlines,
            false, false)

    local blocks = {}
    if rPr ~= '' or pPr ~= '' then
        local raw =
            string.format(
                '<w:p>%s%s</w:p>',
                pPr, runXml)
        table.insert(blocks,
            pandoc.RawBlock(
                'openxml', raw))
    else
        table.insert(blocks,
            pandoc.Para(inlines))
    end

    if #blocks == 1 then
        return blocks[1]
    else
        return blocks
    end
end

local function is_standalone_formline(
    txt)
    if not txt then
        return false
    end
    local stripped =
        txt:gsub('%s+', '')
    return stripped:match(
        '^{formline[^}]*}$') ~= nil
end

local function split_dropcap_initial(inlines)
    local openings = {['“']=true, ['‘']=true, ['«']=true, ['‹']=true,
        ['"']=true, ["'"]=true, ['(']=true, ['[']=true, ['{']=true}
    local found, finished, initialCode = false, false, nil
    local function combining(code)
        return (code >= 0x300 and code <= 0x36f)
            or (code >= 0x1ab0 and code <= 0x1aff)
            or (code >= 0x1dc0 and code <= 0x1dff)
            or (code >= 0x20d0 and code <= 0x20ff)
            or (code >= 0xfe20 and code <= 0xfe2f)
    end
    local function split(items)
        local initial, remainder = {}, {}
        for _, inline in ipairs(items) do
            if finished then
                table.insert(remainder, inline)
            elseif inline.t == 'Str' then
                local first, rest = {}, {}
                for _, code in utf8.codes(inline.text) do
                    local char = utf8.char(code)
                    if finished then
                        table.insert(rest, char)
                    elseif not found and openings[char] then
                        table.insert(first, char)
                    elseif not found then
                        if pandoc.text.upper(char) == pandoc.text.lower(char) then
                            error('HOA_MARKDOWN_STYLE_ERROR: A PDF drop cap must start with a cased letter.', 0)
                        end
                        found = true
                        initialCode = code
                        table.insert(first, char)
                    elseif combining(code) then
                        error('HOA_MARKDOWN_STYLE_ERROR: PDF drop caps require precomposed accented initials.', 0)
                    else
                        finished = true
                        table.insert(rest, char)
                    end
                end
                if #first > 0 then table.insert(initial, pandoc.Str(table.concat(first))) end
                if #rest > 0 then table.insert(remainder, pandoc.Str(table.concat(rest))) end
            elseif inline.t == 'Quoted' then
                local single = inline.quotetype == 'SingleQuote'
                local content = {pandoc.Str(single and '‘' or '“')}
                for _, item in ipairs(inline.content) do table.insert(content, item) end
                table.insert(content, pandoc.Str(single and '’' or '”'))
                local left, right = split(content)
                for _, item in ipairs(left) do table.insert(initial, item) end
                for _, item in ipairs(right) do table.insert(remainder, item) end
            elseif inline.t == 'Emph' or inline.t == 'Strong'
                or inline.t == 'Strikeout' or inline.t == 'SmallCaps'
                or inline.t == 'Span' then
                local left, right = split(inline.content)
                if #left > 0 then
                    local copy = inline:clone()
                    copy.content = left
                    table.insert(initial, copy)
                end
                if #right > 0 then
                    local copy = inline:clone()
                    copy.content = right
                    table.insert(remainder, copy)
                end
            elseif not found and (inline.t == 'Space' or inline.t == 'SoftBreak') and #initial == 0 then
                -- Whitespace between a leading style marker and the paragraph is not printed.
            elseif found then
                finished = true
                table.insert(remainder, inline)
            else
                error('HOA_MARKDOWN_STYLE_ERROR: A PDF drop cap cannot begin with ' .. inline.t .. '.', 0)
            end
        end
        return initial, remainder
    end
    local initial, remainder = split(inlines)
    if not found then
        error('HOA_MARKDOWN_STYLE_ERROR: A PDF drop cap needs an initial letter.', 0)
    end
    return initial, remainder, initialCode
end

local function apply_makeup_to_para(
    para)
    -- Pre-parse style marker (if any) to propagate lineheight to formlines
    local paraTextInitial =
        style_marker_text(para.content)
    local firstStyleMarker =
        paraTextInitial:match(
            '%{[^}]*style[^}]*%}')
    local parentStyle =
        firstStyleMarker and
            parse_style(
                firstStyleMarker:gsub(
                    '^%{', '')
                    :gsub('%}$', '')) or
            nil
    local standaloneFormline =
        is_standalone_formline(
            paraTextInitial)
    -- Helpers to detect images and float wrappers
    local function inline_has_image(
        inlines)
        for _, el in
            ipairs(inlines) do
            if el.t == 'Image' then
                return true
            end
            if el.t == 'RawInline' and
                (el.format:match('latex') or el.format:match('tex')) and
                el.text:find('\\includegraphics', 1, true) then
                return true
            end
            if el.content and
                inline_has_image(
                    el.content) then
                return true
            end
        end
        return false
    end
    local function has_float_raw(
        blocks)
        local function is_floatish(
            raw)
            if not raw.text then
                return false
            end
            return
                raw.text:match(
                    'wrapfigure') or
                    raw.text:match(
                        'w:framePr')
        end
        for _, el in ipairs(blocks) do
            if el.t == 'RawBlock' and
                (el.format:match(
                    'latex') or
                    el.format:match(
                        'tex') or
                    el.format:match(
                        'openxml')) and
                is_floatish(el) then
                return true
            end
            if el.t == 'RawInline' and
                (el.format:match(
                    'latex') or
                    el.format:match(
                        'tex') or
                    el.format:match(
                        'openxml')) and
                is_floatish(el) then
                return true
            end
        end
        return false
    end

    if #para.content == 0 then
        return nil
    end

    -- Handle formline markers in-place before styling
    local newInlines,
        formlineChanged =
        replace_formline_inlines(
            para.content,
            parentStyle,
            {inline=not standaloneFormline})
    para.content = newInlines

    local paraText =
        style_marker_text(para.content)
    local markers = {}
    for m in paraText:gmatch(
        '%{[^}]*style[^}]*%}') do
        table.insert(markers, m)
    end

    -- If no markers, but we injected a formline, return the modified Para
    if #markers == 0 then
        if formlineChanged then
            return
                pandoc.Para(
                    para.content)
        end
        return nil
    end

    local parsed =
        parse_style(
            markers[1]:gsub('^%{',
                ''):gsub('%}$', ''))
    for key in pairs(parsed) do
        if key:match('^dropcap%.') then
            if not parsed.pstyle or not parsed.pstyle:lower():match('^dropcap[23]$') then
                error('HOA_MARKDOWN_STYLE_ERROR: Drop-cap options require pstyle=dropcap2 or pstyle=dropcap3.', 0)
            end
            if key ~= 'dropcap.color' and key ~= 'dropcap.font' then
                error('HOA_MARKDOWN_STYLE_ERROR: Unknown drop-cap option "' .. key .. '".', 0)
            end
        end
    end
    for index, marker in ipairs(markers) do
        if marker:lower():match('%f[%w]pstyle%f[%W]') and
            (index ~= 1 or not parsed.pstyle) then
            error('HOA_MARKDOWN_STYLE_ERROR: Put a valid pstyle in the first style marker.', 0)
        end
        if index ~= 1 then
            for key in pairs(parse_style(marker)) do
                if key:match('^dropcap%.') then
                    error('HOA_MARKDOWN_STYLE_ERROR: Put drop-cap options in the first style marker.', 0)
                end
            end
        end
    end
    local newInlines =
        strip_markers_from_inlines(
            para.content, markers)
    if #newInlines == 0 then
        if parsed.pstyle and parsed.pstyle:lower():match('^dropcap[23]$') then
            error('HOA_MARKDOWN_STYLE_ERROR: A drop cap needs an initial letter.', 0)
        end
        return pandoc.Null()
    end

    local coordinatedImage
    local coordinatedWordImage
    if FORMAT:match('latex') and parsed.pstyle
        and parsed.pstyle:lower():match('^dropcap[23]$')
        and newInlines[1] and newInlines[1].t == 'RawInline'
        and newInlines[1].format == 'latex'
        and newInlines[1].text:match('^\\ifHOAPdfImageStandalone\\noindent') then
        local remainder = pandoc.List()
        for i = 2, #newInlines do remainder:insert(newInlines[i]) end
        if not inline_has_image(remainder) and not has_float_raw(remainder) then
            coordinatedImage = newInlines[1]
            newInlines = remainder
        end
    end

    if FORMAT:match('docx') and parsed.pstyle
        and parsed.pstyle:lower():match('^dropcap[23]$')
        and newInlines[1] and newInlines[1].t == 'RawInline'
        and newInlines[1].format == 'openxml'
        and newInlines[1].text:match('^<w:pPr><w:framePr ')
        and newInlines[1].text:find('w:xAlign="right"', 1, true)
        and newInlines[2] and newInlines[2].t == 'Image'
        and newInlines[3] and newInlines[3].t == 'RawInline'
        and newInlines[3].format == 'openxml'
        and newInlines[3].text:sub(-11) == '</w:p><w:p>' then
        local remainder = pandoc.List()
        for i = 4, #newInlines do remainder:insert(newInlines[i]) end
        while remainder[1] and (remainder[1].t == 'SoftBreak' or remainder[1].t == 'Space') do
            remainder:remove(1)
        end
        if #remainder > 0 and not inline_has_image(remainder) and not has_float_raw(remainder) then
            local image = pandoc.List({newInlines[1], newInlines[2]})
            local caption = newInlines[3].text:sub(1, -12)
            if caption ~= '' then image:insert(pandoc.RawInline('openxml', caption)) end
            coordinatedWordImage = pandoc.Para(image)
            newInlines = remainder
        end
    end

    -- Other images and floating content cannot be styled as paragraphs.
    if inline_has_image(
        para.content) or
        has_float_raw(para.content) then
        if parsed.pstyle and not coordinatedImage and not coordinatedWordImage then
            error('HOA_MARKDOWN_STYLE_ERROR: Paragraph styles cannot be applied to images or floating content.', 0)
        end
        if not coordinatedImage and not coordinatedWordImage then
            return pandoc.Para(newInlines)
        end
    end

    if not parsed or
        not next(parsed) then
        return pandoc.Para(
            newInlines)
    end

    if parsed.pstyle then
        local paragraphStyle = parsed.pstyle:lower()
        if paragraphStyle == 'dropcap2' or paragraphStyle == 'dropcap3' then
            local initialFont
            if parsed['dropcap.font'] then
                initialFont = dropcap_font_aliases[parsed['dropcap.font']:lower()]
                if not initialFont then
                    error('HOA_MARKDOWN_STYLE_ERROR: Unknown drop-cap font "' .. parsed['dropcap.font'] .. '".', 0)
                end
                if not FORMAT:match('html') and not FORMAT:match('latex') and not FORMAT:match('docx') then
                    error('HOA_MARKDOWN_STYLE_ERROR: The dropcap.font option is supported only in HTML, PDF, and Word.', 0)
                end
            end
            local initialColor
            if parsed['dropcap.color'] then
                initialColor = normalize_color_hex(resolve_color(parsed['dropcap.color']))
                if not initialColor then
                    error('HOA_MARKDOWN_STYLE_ERROR: Invalid drop-cap color.', 0)
                end
            end
            if FORMAT:match('html') then
                dropcap_html_used = true
                local style = build_html_style(parsed)
                local classes = {'hoa-' .. paragraphStyle}
                if initialColor then
                    style = style .. (style ~= '' and ';' or '') .. '--hoa-dropcap-color:#' .. initialColor
                    table.insert(classes, 'hoa-dropcap-colored')
                end
                if initialFont then
                    dropcap_html_fonts[initialFont] = true
                    style = style .. (style ~= '' and ';' or '') ..
                        '--hoa-dropcap-font:"HOA Drop Cap ' .. dropcap_fonts[initialFont].family .. '"'
                    if initialFont == 'sans' or initialFont == 'serif' then
                        style = style .. ';--hoa-dropcap-gap:.05em'
                    elseif initialFont == 'decor' then
                        table.insert(classes, 'hoa-dropcap-decor')
                    end
                    table.insert(classes, 'hoa-dropcap-font')
                end
                return pandoc.Div({pandoc.Para(newInlines)},
                    pandoc.Attr('', classes, {style = style}))
            elseif FORMAT:match('latex') then
                if parsed.align and parsed.align ~= 'left' then
                    error('HOA_MARKDOWN_STYLE_ERROR: PDF drop caps do not support this alignment.', 0)
                end
                if format_specific_offset(parsed) then
                    error('HOA_MARKDOWN_STYLE_ERROR: PDF drop caps do not support paragraph offsets.', 0)
                end
                local sizePre, sizePost = latex_size_wrappers(parsed.size)
                local linePre, linePost = latex_lineheight_wrappers(parsed.lineheight)
                if parsed.size and not sizePre then
                    error('HOA_MARKDOWN_STYLE_ERROR: Invalid PDF drop-cap font size.', 0)
                end
                if parsed.lineheight and not linePre then
                    error('HOA_MARKDOWN_STYLE_ERROR: Invalid PDF drop-cap line height.', 0)
                end
                local initial, remainder, initialCode = split_dropcap_initial(newInlines)
                if initialFont == 'decor' then
                    local function contains_emphasis(inlines)
                        for _, inline in ipairs(inlines) do
                            if inline.t == 'Strong' or inline.t == 'Emph'
                                or (inline.content and contains_emphasis(inline.content)) then
                                return true
                            end
                        end
                        return false
                    end
                    if parsed.weight == 'bold' or parsed.style == 'italic' or contains_emphasis(initial) then
                        error('HOA_MARKDOWN_STYLE_ERROR: The decorative PDF drop-cap font has no bold or italic face.', 0)
                    end
                end
                local lines = paragraphStyle:sub(-1)
                local before = '\\begingroup' .. (sizePre or '') .. (linePre or '')
                if parsed.align == 'left' then before = before .. '\\raggedright ' end
                if parsed.weight == 'bold' then before = before .. '\\bfseries ' end
                if parsed.style == 'italic' then before = before .. '\\itshape ' end
                if parsed.color then
                    local color = normalize_color_hex(resolve_color(parsed.color))
                    if not color then
                        error('HOA_MARKDOWN_STYLE_ERROR: Invalid PDF drop-cap color.', 0)
                    end
                    before = before .. '\\color[HTML]{' .. color .. '}'
                end
                local content = pandoc.List()
                if coordinatedImage then content:insert(coordinatedImage) end
                local dropcapCommand = coordinatedImage and '\\HOAFloatDropCap' or '\\HOADropCap'
                content:insert(pandoc.RawInline('latex', before .. dropcapCommand .. '{' .. lines .. '}{'))
                if initialFont then
                    local font = dropcap_fonts[initialFont]
                    local directory = PANDOC_SCRIPT_FILE:match('^(.*)/[^/]+$') or '.'
                    if directory:sub(1, 1) ~= '/' then
                        directory = pandoc.system.get_working_directory() .. '/' .. directory
                    end
                    local path = directory .. '/makeup_styles/dropcap/pdf_fonts/'
                    if path:find('[{}%%#\\\r\n]') then
                        error('HOA_MARKDOWN_STYLE_ERROR: The PDF drop-cap font path contains unsupported characters.', 0)
                    end
                    content:insert(pandoc.RawInline('latex', '{\\HOAInitialFont{' .. initialFont ..
                        '}{\\detokenize{' .. path .. '}}{hoa-dropcap-' .. font.pdf_prefix .. '}{' ..
                        (font.variants and 'bold}{italic}{bolditalic' or 'regular}{regular}{regular') ..
                        '}\\HOARequireInitialGlyph{' .. initialCode .. '}'))
                end
                if initialColor then
                    content:insert(pandoc.RawInline('latex', '\\textcolor[HTML]{' .. initialColor .. '}{'))
                end
                for _, inline in ipairs(initial) do content:insert(inline) end
                if initialFont == 'decor' then
                    content:insert(pandoc.RawInline('latex', '\\HOADropCapOverhang{' .. initialCode .. '}'))
                end
                if initialColor then content:insert(pandoc.RawInline('latex', '}')) end
                if initialFont then content:insert(pandoc.RawInline('latex', '}')) end
                content:insert(pandoc.RawInline('latex', '}{'))
                for _, inline in ipairs(initial) do content:insert(inline) end
                content:insert(pandoc.RawInline('latex', '}'))
                for _, inline in ipairs(remainder) do content:insert(inline) end
                local endCommand = coordinatedImage and '\\HOAFloatDropCapEnd' or '\\HOADropCapEnd'
                content:insert(pandoc.RawInline('latex', endCommand .. '{' .. lines .. '}' ..
                    (linePost or '') .. (sizePost or '') .. '\\endgroup'))
                dropcap_latex_used = true
                return pandoc.Para(content)
            elseif FORMAT:match('docx') then
                if parsed.align and parsed.align ~= 'left' then
                    error('HOA_MARKDOWN_STYLE_ERROR: Word drop caps do not support this alignment.', 0)
                end
                if format_specific_offset(parsed) then
                    error('HOA_MARKDOWN_STYLE_ERROR: Word drop caps do not support paragraph offsets.', 0)
                end
                local initial, remainder = split_dropcap_initial(newInlines)
                hoa_symbol_paragraph_id = hoa_symbol_paragraph_id + 1
                if hoa_symbol_paragraph_id >= 2000000000 then
                    error('Too many styled Word paragraphs in one document.', 0)
                end
                local id = tostring(hoa_symbol_paragraph_id)
                local payload = hoa_marker_hex(paragraphStyle:sub(-1) .. '|' ..
                    (initialFont or 'noto') .. '|' .. (initialColor or ''))
                local content = pandoc.List()
                content:insert(pandoc.RawInline('openxml',
                    '<w:bookmarkStart w:id="' .. id .. '" w:name="HOADrop_' .. payload .. '"/>'))
                for _, inline in ipairs(initial) do content:insert(inline) end
                content:insert(pandoc.RawInline('openxml', '<w:bookmarkEnd w:id="' .. id .. '"/>'))
                for _, inline in ipairs(remainder) do content:insert(inline) end
                parsed.pstyle = nil
                local paragraph = wrap_docx(content, parsed, markers, nil, true)
                if coordinatedWordImage then return {coordinatedWordImage, paragraph} end
                return paragraph
            end
            error('HOA_MARKDOWN_STYLE_ERROR: The ' .. paragraphStyle .. ' style is not supported for ' .. FORMAT .. '.', 0)
        end
        if parsed.pstyle:lower() ~= 'sandwich' then
            error('HOA_MARKDOWN_STYLE_ERROR: Unknown paragraph style "' .. parsed.pstyle .. '".', 0)
        end
        if parsed.align and parsed.align ~= 'center' then
            error('HOA_MARKDOWN_STYLE_ERROR: The sandwich style requires centered alignment.', 0)
        end
        local definition = sandwich_definition()
        if FORMAT:match('html') then
            local style = string.format(
                'display:inline-block;box-sizing:border-box;max-width:100%%;text-align:center;overflow-wrap:anywhere;line-height:normal;border-top:%.12fem solid currentColor;border-bottom:%.12fem solid currentColor;padding:%.12fem 0;',
                definition.border_em, definition.border_em, definition.html_padding_em)
            style = style .. build_html_style(parsed)
            local span = pandoc.Span(newInlines, pandoc.Attr('', {'hoa-sandwich'}, {style = style}))
            return pandoc.Div({pandoc.Para({span})}, pandoc.Attr('', {}, {style = 'text-align:center'}))
        elseif FORMAT:match('latex') then
            sandwich_used = true
            local spec = {}
            for key, value in pairs(parsed) do spec[key] = value end
            local sizePre, sizePost = latex_size_wrappers(spec.size)
            local linePre, linePost = latex_lineheight_wrappers(spec.lineheight)
            if spec.size and not sizePre then
                error('HOA_MARKDOWN_STYLE_ERROR: Invalid sandwich font size.', 0)
            end
            if spec.lineheight and not linePre then
                error('HOA_MARKDOWN_STYLE_ERROR: Invalid sandwich line height.', 0)
            end
            local before = '\\begingroup' .. (sizePre or '') .. (linePre or '')
            if spec.weight == 'bold' then before = before .. '\\bfseries ' end
            if spec.style == 'italic' then before = before .. '\\itshape ' end
            local color = normalize_color_hex(resolve_color(spec.color))
            if color then before = before .. '\\color[HTML]{' .. color .. '}' end
            spec.color = nil
            spec.size, spec.lineheight, spec.weight, spec.style, spec.align, spec.pstyle = nil, nil, nil, nil, nil, nil
            local blocks = wrap_latex(newInlines, spec)
            if #blocks ~= 1 or blocks[1].t ~= 'Para' then
                error('HOA_MARKDOWN_STYLE_ERROR: Cannot apply the sandwich paragraph style.', 0)
            end
            local content = pandoc.List({pandoc.RawInline('latex', before .. '\\begin{HOASandwich}')})
            for _, inline in ipairs(blocks[1].content) do content:insert(inline) end
            content:insert(pandoc.RawInline('latex',
                '\\end{HOASandwich}' .. (linePost or '') .. (sizePost or '') .. '\\endgroup'))
            return pandoc.Para(content)
        elseif FORMAT:match('docx') then
            parsed.align = 'center'
            return wrap_docx(newInlines, parsed, markers, definition.word_style)
        end
        error('HOA_MARKDOWN_STYLE_ERROR: The sandwich style is not supported for ' .. FORMAT .. '.', 0)
    end

    if FORMAT:match('html') then
        local style =
            build_html_style(parsed)
        local attr =
            pandoc.Attr('', {}, {})
        if #style > 0 then
            attr.attributes['style'] =
                style
        end
        return pandoc.Div(
            {pandoc.Para(newInlines)},
            attr)
    elseif FORMAT:match('latex') then
        return wrap_latex(
            newInlines, parsed)
    elseif FORMAT:match('docx') then
        return wrap_docx(
            newInlines, parsed,
            markers)
    else
        return pandoc.Para(
            newInlines)
    end
end

local function apply_makeup_to_header(
    header)
    local textInitial =
        style_marker_text(header.content)
    local firstStyleMarker =
        textInitial:match(
            '%{[^}]*style[^}]*%}')
    local parentStyle =
        firstStyleMarker and
            parse_style(
                firstStyleMarker:gsub(
                    '^%{', '')
                    :gsub('%}$', '')) or
            nil
    local standaloneFormline =
        is_standalone_formline(
            textInitial)
    -- Skip headers containing images; still strip markers
    local function inline_has_image(
        inlines)
        for _, el in
            ipairs(inlines) do
            if el.t == 'Image' then
                return true
            end
            if el.content and
                inline_has_image(
                    el.content) then
                return true
            end
        end
        return false
    end

    if #header.content == 0 then
        return nil
    end

    -- Handle formline markers inside headers too
    local newInlinesH,
        formlineChangedH =
        replace_formline_inlines(
            header.content,
            parentStyle,
            {inline=not standaloneFormline})
    header.content = newInlinesH

    local text = style_marker_text(header.content)
    local markers = {}
    for m in text:gmatch(
        '%{[^}]*style[^}]*%}') do
        table.insert(markers, m)
    end
    if #markers == 0 then
        if formlineChangedH then
            return
                pandoc.Header(
                    header.level,
                    newInlinesH,
                    header.attr)
        end
        return nil
    end
    local parsed =
        parse_style(
            markers[1]:gsub('^%{',
                ''):gsub('%}$', ''))
    for _, marker in ipairs(markers) do
        if marker:lower():match('%f[%w]pstyle%f[%W]') then
            error('HOA_MARKDOWN_STYLE_ERROR: Paragraph styles cannot be applied to headings.', 0)
        end
        for key in pairs(parse_style(marker)) do
            if key:match('^dropcap%.') then
                error('HOA_MARKDOWN_STYLE_ERROR: Drop-cap options cannot be applied to headings.', 0)
            end
        end
    end
    local newInlines =
        strip_markers_from_inlines(
            header.content, markers)
    if #newInlines == 0 then
        return pandoc.Null()
    end

    if inline_has_image(
        header.content) then
        return pandoc.Header(
            header.level,
            newInlines, header.attr)
    end

    if not parsed or
        not next(parsed) then
        return pandoc.Header(
            header.level,
            newInlines, header.attr)
    end
    local markerId =
        markers[1]:match(
            '#([%w_-]+)')
    if markerId and
        (not header.identifier or
            header.identifier == '') then
        header.identifier =
            markerId
    end

    if FORMAT:match('html') then
        local style =
            build_html_style(parsed)
        local attr = header.attr
        if style and #style > 0 then
            attr.attributes['style'] =
                style
        end
        return pandoc.Header(
            header.level,
            newInlines, attr)
    elseif FORMAT:match('latex') then
        local applied = newInlines
        local sizePre, sizePost =
            latex_size_wrappers(
                parsed.size)
        if sizePre then
            applied =
                wrap_inline_latex(
                    applied,
                    sizePre,
                    sizePost)
        end
        local colorHex =
            normalize_color_hex(
                resolve_color(
                    parsed.color))
        if colorHex then
            applied =
                wrap_inline_latex(
                    applied,
                    '\\textcolor[HTML]{' ..
                        colorHex ..
                        '}{', '}')
        end
        if parsed.weight == 'bold' then
            applied =
                wrap_inline_latex(
                    applied,
                    '\\textbf{',
                    '}')
        end
        if parsed.style == 'italic' then
            applied =
                wrap_inline_latex(
                    applied,
                    '\\textit{',
                    '}')
        end
        local offsetPt =
            offset_to_pt(
                parsed.offset)
        if offsetPt then
            offsetPt =
                offsetPt *
                    effective_offset_scale(
                        parsed)
        end
        applied =
            raisebox_inline(
                applied, offsetPt)
        return pandoc.Header(
            header.level, applied,
            header.attr)
    elseif FORMAT:match('docx') then
        if parsed.style == 'italic' then
            newInlines = pandoc.walk_block(pandoc.Plain(newInlines), {
                Emph = function(emphasis) return emphasis.content end
            }).content
            newInlines = pandoc.List({pandoc.Emph(newInlines)})
        end
        return pandoc.Header(
            header.level,
            newInlines, header.attr)
    else
        return pandoc.Header(
            header.level,
            newInlines, header.attr)
    end
end

local function style_search_text(inlines)
    local parts = {}
    local function collect(items)
        for _, inline in ipairs(items) do
            if inline.t == 'Str' then
                parts[#parts + 1] = inline.text
            elseif inline.t == 'Space' then
                parts[#parts + 1] = ' '
            elseif inline.t ~= 'Image' and inline.content
                and inline.t ~= 'Note' then
                parts[#parts + 1] = '\0'
                collect(inline.content)
                parts[#parts + 1] = '\0'
            else
                parts[#parts + 1] = '\0'
            end
        end
    end
    collect(inlines)
    local text = table.concat(parts):gsub('%{[^}]*style[^}]*%}', '\0')
    local longest = ''
    for part in text:gmatch('[^%z]+') do
        part = part:gsub('%s+', ' '):match('^%s*(.-)%s*$')
        if #part > #longest then longest = part end
    end
    return pandoc.text.sub(longest, 1, 120)
end

local function with_style_context(block, handler)
    local original = style_marker_text(block.content)
    local nearby = original:match('%{[^}]*style[^}]*%}') and style_search_text(block.content) or ''
    local ok, result = pcall(handler, block)
    if ok then
        return result
    end
    if type(result) == 'string' and result:find('HOA_MARKDOWN_STYLE_ERROR:', 1, true) then
        local markers = {}
        for marker in original:gmatch('%{[^}]*style[^}]*%}') do
            markers[#markers + 1] = pandoc.text.sub(marker:gsub('%z', ' '):gsub('%s+', ' '), 1, 200)
            if #markers == 3 then break end
        end
        if #markers > 0 then
            local context = 'Style marker: ' .. table.concat(markers, ' ')
            if nearby ~= '' then
                context = context .. ' | Nearby text: ' .. nearby
            end
            error(result .. '\nHOA_MARKDOWN_STYLE_CONTEXT: ' .. context, 0)
        end
    end
    error(result, 0)
end

function Para(para)
    return with_style_context(para, apply_makeup_to_para)
end

function Plain(el)
    return with_style_context(el, function(block)
        local marker = style_marker_text(block.content):match('%{[^}]*style[^}]*%}')
        if marker and marker:lower():match('%f[%w]pstyle%f[%W]') then
            error('HOA_MARKDOWN_STYLE_ERROR: Paragraph styles cannot be applied to list items or plain blocks.', 0)
        end
        return apply_makeup_to_para(pandoc.Para(block.content))
    end)
end

local function reject_list_paragraph_styles(list)
    local function check(block)
        return with_style_context(block, function(item)
            local marker = style_marker_text(item.content):match('%{[^}]*style[^}]*%}')
            if marker and marker:lower():match('%f[%w]pstyle%f[%W]') then
                error('HOA_MARKDOWN_STYLE_ERROR: Paragraph styles cannot be applied to list items.', 0)
            end
        end)
    end
    pandoc.walk_block(list, {Para=check, Plain=check})
end

return {{Meta=Meta}, {BulletList=reject_list_paragraph_styles, OrderedList=reject_list_paragraph_styles},
    {Para=Para, Plain=Plain,
    Header=function(header) return with_style_context(header, apply_makeup_to_header) end,
    Str=handle_formline_inline,
    RawInline=handle_formline_inline,
    Pandoc=Pandoc}}
