-- Pandoc filter for inline ballot symbols: HTML embeds a font, Word marks
-- symbols for postprocessing, and LaTeX uses the engine-specific symbol header.
local script_dir = PANDOC_SCRIPT_FILE:match("^(.*[/\\])") or ""
local syntax = dofile(script_dir .. "inline-symbol-syntax.lua")
local used = false
local next_id = 1000000000
local codes = { ["☐"] = "2610", ["☑"] = "2611", ["☒"] = "2612", ["▢"] = "25A2" }

local function html_symbol(part)
    used = true
    local style = "font-family:'HOA Inline Symbols',sans-serif;font-size:"
        .. string.format("%.17g", part.size) .. (part.relative and "em" or "pt")
    if part.color then style = style .. ";color:" .. part.color end
    if part.offset and part.offset ~= 0 then
        style = style .. ";position:relative;top:" .. string.format("%.17g", -part.offset) .. "px"
    end
    return { pandoc.Span({ pandoc.Str(part.symbol) }, pandoc.Attr("", { "hoa-inline-symbol" }, { { "style", style } })) }
end

local function hex(text)
    return (text:gsub(".", function(char) return string.format("%02X", char:byte()) end))
end

local function word_symbol(part)
    next_id = next_id + 1
    if next_id >= 1500000000 then error("Too many inline symbols in one document.", 0) end
    local id = tostring(next_id)
    local payload = table.concat({
        part.relative and "R" or "A",
        string.format("%.17g", part.size),
        part.color or "",
        part.offset and string.format("%.17g", part.offset) or ""
    }, "|")
    return {
        pandoc.RawInline("openxml", '<w:bookmarkStart w:id="' .. id .. '" w:name="HOASym_' .. hex(payload) .. '"/>'),
        pandoc.Str(part.symbol),
        pandoc.RawInline("openxml", '<w:bookmarkEnd w:id="' .. id .. '"/>')
    }
end

local function latex_symbol(part)
    local offset = (part.offset or 0) * 0.75
    local command = string.format("\\protect\\HOAInlineSymbol{%s}{%s}{%.8f}{%s}{%.8f}",
        codes[part.symbol], part.relative and "R" or "A", part.size,
        part.color and part.color:sub(2) or "", offset)
    return { pandoc.RawInline("latex", command) }
end

local symbol
if FORMAT:match("^html") then
    symbol = html_symbol
elseif FORMAT:match("docx") then
    symbol = word_symbol
elseif FORMAT:match("latex") then
    symbol = latex_symbol
else
    return {}
end

local function process(block)
    local ok, content, changed = pcall(syntax.transform_inlines, block.content, symbol)
    if not ok then error("HOA_INLINE_SYMBOL_ERROR: " .. tostring(content), 0) end
    if changed then block.content = content; return block end
end

local function base64(data)
    local alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/"
    return ((data:gsub(".", function(char)
        local byte = char:byte()
        local bits = ""
        for i = 7, 0, -1 do bits = bits .. (math.floor(byte / 2^i) % 2) end
        return bits
    end) .. "0000"):gsub("%d%d%d?%d?%d?%d?", function(bits)
        if #bits < 6 then return "" end
        local value = 0
        for i = 1, 6 do value = value * 2 + tonumber(bits:sub(i, i)) end
        return alphabet:sub(value + 1, value + 1)
    end) .. ({ "", "==", "=" })[#data % 3 + 1])
end

local function document(doc)
    if not used then return end
    local path = script_dir .. "../fonts/NotoSansSymbols2/NotoSansSymbols2-Regular-subset.ttf"
    local file, err = io.open(path, "rb")
    if not file then error("HOA_INLINE_SYMBOL_CONFIG_ERROR: cannot read symbol font: " .. tostring(err), 0) end
    local data, read_err = file:read("*a")
    local closed, close_err = file:close()
    if not data or not closed then
        error("HOA_INLINE_SYMBOL_CONFIG_ERROR: cannot read symbol font: " .. tostring(read_err or close_err), 0)
    end
    doc.blocks:insert(1, pandoc.RawBlock("html",
        "<style>@font-face{font-family:'HOA Inline Symbols';src:url(data:font/ttf;base64,"
        .. base64(data) .. ") format('truetype');font-weight:normal;font-style:normal}</style>"))
    return doc
end

if symbol == html_symbol then
    return { { Para = process, Plain = process, Header = process }, { Pandoc = document } }
end
return { { Para = process, Plain = process, Header = process } }
