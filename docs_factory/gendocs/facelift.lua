-- Facelift filter: lightweight styling hints for paragraphs (alignment, size, weight, style, font, color)
-- Syntax: start a paragraph with a marker like
--   {style align=center size=1.2em weight=bold style=italic font="Georgia" color="#333"}
-- The marker is stripped; the remaining paragraph content is wrapped with format-specific styling.
-- Supported keys: align (left|center|right|justify), size (e.g., 1.1em, 120%), weight (bold|normal),
-- style (italic|normal), font (e.g., "Georgia"), color (CSS color), lineheight (e.g., 1.4).
-- HTML: applies inline styles on a Div wrapper.
-- LaTeX/PDF: wraps with alignment environments/commands and size/style macros.
-- DOCX: best-effort via style attribute on a Div (Pandoc may map some inline styles; verify outputs).

local stringify = (require "pandoc.utils").stringify

local function trim(s)
  return (s:gsub('^%s+', ''):gsub('%s+$', ''))
end

local function parse_style(str)
  local out = {}
  local cleaned = trim(str)
  -- Drop a bare "style" marker (class) if present
  cleaned = cleaned:gsub('%f[%w][sS][tT][yY][lL][eE]%f[%W]', '')

  -- Drop leading id/class tokens like #custom_heading or .someclass so we can parse key=value
  cleaned = cleaned:gsub('^[#.][%w_-]+%s*', '')
  cleaned = cleaned:gsub('%s+[#.][%w_-]+', '')

  -- Capture key/value pairs regardless of whether they are separated by
  -- whitespace or semicolons; ignore tokens without an equals sign.
  for k, v in cleaned:gmatch('([%w_-]+)%s*=%s*"([^"]-)"') do
    out[k] = trim(v)
  end
  for k, v in cleaned:gmatch("([%w_-]+)%s*=%s*'([^']-)'") do
    out[k] = trim(v)
  end
  for k, v in cleaned:gmatch('([%w_-]+)%s*=%s*([%w%._#%-]+)') do
    if not out[k] then out[k] = trim(v) end
  end
  return out
end

local function build_html_style(spec)
  local parts = {}
  if spec.align then table.insert(parts, 'text-align:' .. spec.align) end
  if spec.size then table.insert(parts, 'font-size:' .. spec.size) end
  if spec.weight then table.insert(parts, 'font-weight:' .. spec.weight) end
  if spec.style then table.insert(parts, 'font-style:' .. spec.style) end
  if spec.font then table.insert(parts, 'font-family:' .. spec.font) end
  if spec.color then table.insert(parts, 'color:' .. spec.color) end
  if spec.lineheight then table.insert(parts, 'line-height:' .. spec.lineheight) end
  return table.concat(parts, ';')
end

local function wrap_latex(inlines, spec)
  local blocks = {}
  local before, after = {}, {}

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

  local content = pandoc.Plain(inlines)

  -- text size
  if spec.size then
    -- map a few common sizes; default to \normalsize
    local sizeMap = {
      ['small'] = '\\small ',
      ['normal'] = '\\normalsize ',
      ['large'] = '\\large ',
      ['larger'] = '\\Large ',
      ['huge'] = '\\huge '
    }
    local szCmd = sizeMap[spec.size] or nil
    if not szCmd and spec.size:match('^%d') then
      -- em/pt not directly mapped; leave to user-defined size commands
      szCmd = ''
    end
    if szCmd ~= nil then
      content = pandoc.Para({ pandoc.RawInline('latex', szCmd), pandoc.Span(content.content) })
    end
  end

  -- weight/style
  local applied = content
  if spec.weight == 'bold' then
    applied = pandoc.Para({ pandoc.RawInline('latex', '\\textbf{'), pandoc.Span(content.content), pandoc.RawInline('latex', '}') })
  end
  if spec.style == 'italic' then
    applied = pandoc.Para({ pandoc.RawInline('latex', '\\textit{'), pandoc.Span(applied.content), pandoc.RawInline('latex', '}') })
  end

  table.insert(blocks, applied)

  if #after > 0 then
    -- prepend before, append after
    local all = {}
    for _, b in ipairs(before) do table.insert(all, b) end
    for _, b in ipairs(blocks) do table.insert(all, b) end
    for _, b in ipairs(after) do table.insert(all, b) end
    return all
  else
    return blocks
  end
end

local function apply_facelift_to_para(para)
  if #para.content == 0 then return nil end

  -- Work on the paragraph as a whole so markers split across inlines are handled
  local paraText = stringify(para)
  local marker = paraText:match('%{[^}]*style[^}]*%}')
  if not marker then return nil end

  local bodyText = paraText:gsub('%{[^}]*style[^}]*%}', '')
  bodyText = bodyText:gsub('^%s+', ''):gsub('%s+$', '')
  if bodyText == '' then return pandoc.Null() end

  local parsed = parse_style(marker:gsub('^%{', ''):gsub('%}$', ''))
  if not parsed or not next(parsed) then return nil end

  -- Reparse the remaining text into inlines so formatting is preserved reasonably
  local blocks = pandoc.read(bodyText, 'markdown').blocks
  local newInlines = {}
  if #blocks > 0 and blocks[1].t == 'Para' then
    newInlines = blocks[1].content
  else
    table.insert(newInlines, pandoc.Str(bodyText))
  end

  if FORMAT:match('html') then
    local style = build_html_style(parsed)
    local attr = pandoc.Attr('', {}, {})
    if #style > 0 then attr.attributes['style'] = style end
    io.stderr:write("FACELIFT HTML style applied: " .. (style or "") .. "\n")
    return pandoc.Div({ pandoc.Para(newInlines) }, attr)
  elseif FORMAT:match('latex') then
    return wrap_latex(newInlines, parsed)
  elseif FORMAT:match('docx') then
    local style = build_html_style(parsed)
    local attr = pandoc.Attr('', {}, {})
    if #style > 0 then attr.attributes['style'] = style end
    io.stderr:write("FACELIFT DOCX style applied: " .. (style or "") .. "\n")
    return pandoc.Div({ pandoc.Para(newInlines) }, attr)
  else
    return pandoc.Para(newInlines)
  end
end

function Para(para)
  local styled = apply_facelift_to_para(para)
  if styled then return styled end
  return nil
end

return {
  { Para = Para }
}

