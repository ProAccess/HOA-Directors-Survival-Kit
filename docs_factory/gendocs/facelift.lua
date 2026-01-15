-- Facelift filter: lightweight styling hints for paragraphs (alignment, size, weight, style, font, color)
-- Syntax: prefix a paragraph or header with a marker, e.g.:
--   {style align=center size=1.2em weight=bold style=italic font="Georgia" color="#333"}
-- Markers are stripped; remaining content keeps inline markdown formatting.
-- HTML: inline styles on a Div wrapper. LaTeX: environments/macros. DOCX: OpenXML paragraph/run.

local stringify = (require "pandoc.utils").stringify

local DEFAULT_FONT_PT = 11 -- matches rmarkdown default body size

local function log_docx(context, marker, spec)
  local function val(x) return x or '' end
  io.stderr:write(string.format(
    "FACELIFT %s marker=%s align=%s size=%s weight=%s style=%s font=%s color=%s lineheight=%s\n",
    context or 'DOCX', marker or '',
    val(spec.align), val(spec.size), val(spec.weight), val(spec.style), val(spec.font), val(spec.color), val(spec.lineheight)
  ))
end

local function trim(s)
  return (s:gsub('^%s+', ''):gsub('%s+$', ''))
end

local function parse_style(str)
  local out = {}
  local cleaned = trim(str)
  cleaned = cleaned:gsub('%f[%w][sS][tT][yY][lL][eE]%f[%W]', '')
  cleaned = cleaned:gsub('^[#.][%w_-]+%s*', '')
  cleaned = cleaned:gsub('%s+[#.][%w_-]+', '')
  for k, v in cleaned:gmatch('([%w_-]+)%s*=%s*"([^"]-)"') do out[k] = trim(v) end
  for k, v in cleaned:gmatch("([%w_-]+)%s*=%s*'([^']-)'") do out[k] = trim(v) end
  for k, v in cleaned:gmatch('([%w_-]+)%s*=%s*([%w%._#%-]+)') do if not out[k] then out[k] = trim(v) end end
  return out
end

local function normalize_color_hex(color)
  if not color then return nil end
  local hex = color:gsub('#', ''):gsub('%s+', '')
  if not hex:match('^[%x]+$') then return nil end
  if #hex == 3 then
    hex = hex:sub(1,1):rep(2) .. hex:sub(2,2):rep(2) .. hex:sub(3,3):rep(2)
  elseif #hex ~= 6 then
    return nil
  end
  return hex:upper()
end

local function wrap_inline_latex(inlines, pre, post)
  local out = { pandoc.RawInline('latex', pre) }
  for _, inline in ipairs(inlines) do table.insert(out, inline) end
  if post and #post > 0 then table.insert(out, pandoc.RawInline('latex', post)) end
  return out
end

local function latex_size_wrappers(sizeStr)
  if not sizeStr then return nil, nil end
  local map = { small='\\small ', normal='\\normalsize ', large='\\large ', larger='\\Large ', huge='\\huge ' }
  if map[sizeStr] then return map[sizeStr], '' end
  local function mk(pt)
    local leading = pt * 1.2
    return string.format('\\begingroup\\fontsize{%.2fpt}{%.2fpt}\\selectfont ', pt, leading), '\\endgroup'
  end
  local percent = sizeStr:match('^(%d+%.?%d*)%%$')
  if percent then return mk(DEFAULT_FONT_PT * (tonumber(percent)/100)) end
  local factor = tonumber(sizeStr)
  if factor then return mk(DEFAULT_FONT_PT * factor) end
  local num, unit = sizeStr:match('^(%d+%.?%d*)([a-zA-Z]+)$')
  if num and unit then
    local n = tonumber(num); local u = unit:lower()
    if u=='pt' then return mk(n) end
    if u=='em' then return mk(DEFAULT_FONT_PT * n) end
    if u=='px' then return mk(n*0.75) end
    if u=='cm' then return mk(n*28.3465) end
    if u=='mm' then return mk(n*2.83465) end
    if u=='in' then return mk(n*72.0) end
    local leading = n*1.2
    return string.format('\\begingroup\\fontsize{%s%s}{%.2f%s}\\selectfont ', num, unit, leading, unit), '\\endgroup'
  end
  return nil, nil
end

local function to_half_points(sizeStr)
  if not sizeStr then return nil end
  local percent = sizeStr:match('^(%d+%.?%d*)%%$')
  if percent then return math.floor(DEFAULT_FONT_PT * (tonumber(percent)/100) * 2 + 0.5) end
  local factor = tonumber(sizeStr)
  if factor then return math.floor(DEFAULT_FONT_PT * factor * 2 + 0.5) end
  local num, unit = sizeStr:match('^(%d+%.?%d*)([a-zA-Z]+)$')
  if num and unit then
    local n = tonumber(num)
    if unit=='pt' then return math.floor(n*2+0.5) end
    if unit=='em' then return math.floor(DEFAULT_FONT_PT*n*2+0.5) end
    if unit=='px' then return math.floor((n*0.75)*2+0.5) end
  end
  return nil
end

local function escape_xml(text)
  return text:gsub('&','&amp;'):gsub('<','&lt;'):gsub('>','&gt;'):gsub('"','&quot;'):gsub("'",'&apos;')
end

local function build_html_style(spec)
  local parts = {}
  if spec.align then table.insert(parts, 'text-align:'..spec.align) end
  if spec.size then table.insert(parts, 'font-size:'..spec.size) end
  if spec.weight then table.insert(parts, 'font-weight:'..spec.weight) end
  if spec.style then table.insert(parts, 'font-style:'..spec.style) end
  if spec.font then table.insert(parts, 'font-family:'..spec.font) end
  if spec.color then table.insert(parts, 'color:'..spec.color) end
  if spec.lineheight then table.insert(parts, 'line-height:'..spec.lineheight) end
  return table.concat(parts, ';')
end

local function strip_markers_from_inlines(inlines, markers)
  local out = {}
  local in_marker = false

  local function strip_token(txt)
    if not txt or txt == '' then return '' end
    local result = ''
    local pos = 1
    while pos <= #txt do
      if in_marker then
        local closePos = txt:find('}', pos, true)
        if closePos then
          in_marker = false
          pos = closePos + 1
        else
          return result -- rest of token is inside marker
        end
      else
        local startPos = txt:find('{', pos, true)
        if not startPos then
          result = result .. txt:sub(pos)
          break
        end
        if startPos > pos then
          result = result .. txt:sub(pos, startPos - 1)
        end
        local closePos = txt:find('}', startPos + 1, true)
        if closePos then
          local chunk = txt:sub(startPos, closePos)
          if chunk:match('style') then
            pos = closePos + 1 -- drop marker
          else
            result = result .. chunk
            pos = closePos + 1
          end
        else
          local chunk = txt:sub(startPos)
          if chunk:match('style') then
            in_marker = true
            pos = #txt + 1 -- consume rest
          else
            result = result .. chunk
            break
          end
        end
      end
    end
    return result
  end

  for _, inline in ipairs(inlines) do
    if inline.t == 'Str' then
      local txt = strip_token(inline.text)
      if markers then
        for _, m in ipairs(markers) do
          txt = txt:gsub(m, '')
        end
      end
      if txt ~= '' then table.insert(out, pandoc.Str(txt)) end
    else
      table.insert(out, inline)
    end
  end
  return out
end

local function wrap_latex(inlines, spec)
  local blocks, before, after = {}, {}, {}
  if spec.align == 'center' then
    table.insert(before, pandoc.RawBlock('latex', '\n\\begin{center}'))
    table.insert(after, pandoc.RawBlock('latex', '\n\\end{center}'))
  elseif spec.align == 'right' then
    table.insert(before, pandoc.RawBlock('latex', '\n\\begin{flushright}'))
    table.insert(after, pandoc.RawBlock('latex', '\n\\end{flushright}'))
  elseif spec.align == 'justify' then
    table.insert(before, pandoc.RawBlock('latex', '\n\\begin{justify}'))
    table.insert(after, pandoc.RawBlock('latex', '\n\\end{justify}'))
  end
  local applied = pandoc.Plain(inlines).content
  local sizePre, sizePost = latex_size_wrappers(spec.size)
  if sizePre then applied = wrap_inline_latex(applied, sizePre, sizePost) end
  local colorHex = normalize_color_hex(spec.color)
  if colorHex then applied = wrap_inline_latex(applied, '\\textcolor[HTML]{'..colorHex..'}{', '}') end
  if spec.weight == 'bold' then applied = wrap_inline_latex(applied, '\\textbf{', '}') end
  if spec.style == 'italic' then applied = wrap_inline_latex(applied, '\\textit{', '}') end
  table.insert(blocks, pandoc.Para(applied))
  if #after > 0 then
    local all = {}
    for _, b in ipairs(before) do table.insert(all, b) end
    for _, b in ipairs(blocks) do table.insert(all, b) end
    for _, b in ipairs(after) do table.insert(all, b) end
    return all
  else
    return blocks
  end
end

local function wrap_docx(inlines, spec, markers)
  local alignMap = { center = 'center', right = 'right', justify = 'both', left = 'left' }
  local jc = alignMap[spec.align]

  local rProps = {}
  local hp = to_half_points(spec.size)
  if spec.font then
    local f = escape_xml(spec.font)
    table.insert(rProps, string.format('<w:rFonts w:ascii="%s" w:hAnsi="%s"/>', f, f))
  end
  if hp then
    table.insert(rProps, string.format('<w:sz w:val="%d"/>', hp))
    table.insert(rProps, string.format('<w:szCs w:val="%d"/>', hp))
  end
  local colorHex = normalize_color_hex(spec.color)
  if colorHex then table.insert(rProps, string.format('<w:color w:val="%s"/>', colorHex)) end
  if spec.weight == 'bold' then table.insert(rProps, '<w:b/>') end
  if spec.style == 'italic' then table.insert(rProps, '<w:i/>') end

  local pPr = jc and string.format('<w:pPr><w:jc w:val="%s"/></w:pPr>', jc) or ''
  local baseRPr = #rProps > 0 and ('<w:rPr>' .. table.concat(rProps) .. '</w:rPr>') or ''

  local function build_rpr(addBold, addItalic)
    if baseRPr == '' and not addBold and not addItalic then return '' end
    local props = {}
    if baseRPr ~= '' then table.insert(props, baseRPr:match('<w:rPr>(.*)</w:rPr>') or '') end
    if addBold and not baseRPr:match('<w:b') then table.insert(props, '<w:b/>') end
    if addItalic and not baseRPr:match('<w:i') then table.insert(props, '<w:i/>') end
    return '<w:rPr>' .. table.concat(props) .. '</w:rPr>'
  end

  local function render_inlines(list, bold, italic)
    local pieces = {}
    for _, itm in ipairs(list) do
      if itm.t == 'Str' then
        local t = itm.text
        if t and #t > 0 then
          local rpr = build_rpr(bold, italic)
          table.insert(pieces, string.format('<w:r>%s<w:t xml:space="preserve">%s</w:t></w:r>', rpr, escape_xml(t)))
        end
      elseif itm.t == 'Space' then
        local rpr = build_rpr(bold, italic)
        table.insert(pieces, string.format('<w:r>%s<w:t xml:space="preserve">%s</w:t></w:r>', rpr, ' '))
      elseif itm.t == 'SoftBreak' or itm.t == 'LineBreak' then
        table.insert(pieces, '<w:br/>')
      elseif itm.t == 'Emph' then
        table.insert(pieces, render_inlines(itm.content or itm.c or {}, bold, true))
      elseif itm.t == 'Strong' then
        table.insert(pieces, render_inlines(itm.content or itm.c or {}, true, italic))
      elseif itm.t == 'Code' then
        local rpr = build_rpr(bold, italic)
        table.insert(pieces, string.format('<w:r>%s<w:t xml:space="preserve">%s</w:t></w:r>', rpr, escape_xml(itm.text or '')))
      end
    end
    return table.concat(pieces)
  end

  local runXml = render_inlines(inlines, false, false)

  local blocks = {}
  if rPr ~= '' or pPr ~= '' then
    local raw = string.format('<w:p>%s<w:r>%s%s</w:r></w:p>', pPr, rPr, runXml)
    table.insert(blocks, pandoc.RawBlock('openxml', raw))
  else
    table.insert(blocks, pandoc.Para(inlines))
  end

  local markerStr = markers and markers[1] or ''
  log_docx('DOCX Para', markerStr, spec)

  if #blocks == 1 then return blocks[1] else return blocks end
end

local function apply_facelift_to_para(para)
  if #para.content == 0 then return nil end
  local paraText = stringify(para)
  local markers = {}
  for m in paraText:gmatch('%{[^}]*style[^}]*%}') do table.insert(markers, m) end
  if #markers == 0 then return nil end
  local parsed = parse_style(markers[1]:gsub('^%{',''):gsub('%}$',''))
  if not parsed or not next(parsed) then return nil end
  local newInlines = strip_markers_from_inlines(para.content, markers)
  if #newInlines == 0 then return pandoc.Null() end

  if FORMAT:match('html') then
    local style = build_html_style(parsed)
    local attr = pandoc.Attr('', {}, {})
    if #style > 0 then attr.attributes['style'] = style end
    return pandoc.Div({ pandoc.Para(newInlines) }, attr)
  elseif FORMAT:match('latex') then
    return wrap_latex(newInlines, parsed)
  elseif FORMAT:match('docx') then
    return wrap_docx(newInlines, parsed, markers)
  else
    return pandoc.Para(newInlines)
  end
end

local function apply_facelift_to_header(header)
  if #header.content == 0 then return nil end
  local text = stringify(header)
  local markers = {}
  for m in text:gmatch('%{[^}]*style[^}]*%}') do table.insert(markers, m) end
  if #markers == 0 then return nil end
  local parsed = parse_style(markers[1]:gsub('^%{',''):gsub('%}$',''))
  if not parsed or not next(parsed) then return nil end
  local newInlines = strip_markers_from_inlines(header.content, markers)
  if #newInlines == 0 then return pandoc.Null() end
  local markerId = markers[1]:match('#([%w_-]+)')
  if markerId and (not header.identifier or header.identifier == '') then header.identifier = markerId end

  if FORMAT:match('html') then
    local style = build_html_style(parsed)
    local attr = header.attr
    if style and #style > 0 then attr.attributes['style'] = style end
    return pandoc.Header(header.level, newInlines, attr)
  elseif FORMAT:match('latex') then
    local applied = newInlines
    local sizePre, sizePost = latex_size_wrappers(parsed.size)
    if sizePre then applied = wrap_inline_latex(applied, sizePre, sizePost) end
    local colorHex = normalize_color_hex(parsed.color)
    if colorHex then applied = wrap_inline_latex(applied, '\\textcolor[HTML]{'..colorHex..'}{', '}') end
    if parsed.weight == 'bold' then applied = wrap_inline_latex(applied, '\\textbf{', '}') end
    if parsed.style == 'italic' then applied = wrap_inline_latex(applied, '\\textit{', '}') end
    return pandoc.Header(header.level, applied, header.attr)
  elseif FORMAT:match('docx') then
    log_docx('DOCX Header', markers[1], parsed)
    return pandoc.Header(header.level, newInlines, header.attr)
  else
    return pandoc.Header(header.level, newInlines, header.attr)
  end
end

function Para(para)
  local styled = apply_facelift_to_para(para)
  if styled then return styled end
  return nil
end

function Plain(el)
  local styled = apply_facelift_to_para(pandoc.Para(el.content))
  if styled then return styled end
  return nil
end

return {
  { Para = Para, Plain = Plain, Header = apply_facelift_to_header }
}

