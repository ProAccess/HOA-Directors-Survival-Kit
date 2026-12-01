-- Pandoc HTML filter: formats inline ballot symbols and embeds their font in published pages.
-- Symbol syntax and defaults are shared with the Word and PDF filters.
local script_dir = PANDOC_SCRIPT_FILE:match("^(.*[/\\])") or ""
local syntax = dofile(script_dir .. "inline-symbol-syntax.lua")
local used = false

local function symbol(part)
    used = true
    local style = "font-family:'HOA Inline Symbols',sans-serif;font-size:"
        .. string.format("%.17g", part.size) .. (part.relative and "em" or "pt")
    if part.color then style = style .. ";color:" .. part.color end
    if part.offset and part.offset ~= 0 then
        style = style .. ";position:relative;top:" .. string.format("%.17g", -part.offset) .. "px"
    end
    return { pandoc.Span({ pandoc.Str(part.symbol) }, pandoc.Attr("", { "hoa-inline-symbol" }, { { "style", style } })) }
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
    local path = script_dir .. "fonts/NotoSansSymbols2/NotoSansSymbols2-Regular-subset.ttf"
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

if not FORMAT:match("^html") then return {} end
return { { Para = process, Plain = process, Header = process }, { Pandoc = document } }
