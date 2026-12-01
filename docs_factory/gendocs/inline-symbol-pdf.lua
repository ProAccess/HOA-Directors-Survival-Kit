-- Pandoc PDF filter: converts inline ballot symbols to LaTeX commands consumed by
-- the pdfLaTeX or XeLaTeX symbol header.
local script_dir = PANDOC_SCRIPT_FILE:match("^(.*[/\\])") or ""
local syntax = dofile(script_dir .. "inline-symbol-syntax.lua")
local codes = { ["☐"] = "2610", ["☑"] = "2611", ["☒"] = "2612", ["▢"] = "25A2" }

local function symbol(part)
    local offset = (part.offset or 0) * 0.75
    local command = string.format("\\protect\\HOAInlineSymbol{%s}{%s}{%.8f}{%s}{%.8f}",
        codes[part.symbol], part.relative and "R" or "A", part.size,
        part.color and part.color:sub(2) or "", offset)
    return { pandoc.RawInline("latex", command) }
end

local function process(block)
    local ok, content, changed = pcall(syntax.transform_inlines, block.content, symbol)
    if not ok then error("HOA_INLINE_SYMBOL_ERROR: " .. tostring(content), 0) end
    if changed then block.content = content; return block end
end

if not FORMAT:match("latex") then return {} end
return { { Para = process, Plain = process, Header = process } }
