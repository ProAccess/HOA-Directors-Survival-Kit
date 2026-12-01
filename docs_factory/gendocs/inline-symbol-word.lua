-- Pandoc Word filter: marks inline ballot symbols for formatting and font embedding
-- by WordSymbolPostProcessor after the DOCX is generated.
local script_dir = PANDOC_SCRIPT_FILE:match("^(.*[/\\])") or ""
local syntax = dofile(script_dir .. "inline-symbol-syntax.lua")
local next_id = 1000000000

local function hex(text)
    return (text:gsub(".", function(char) return string.format("%02X", char:byte()) end))
end

local function symbol(part)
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

local function process(block)
    local ok, content, changed = pcall(syntax.transform_inlines, block.content, symbol)
    if not ok then error("HOA_INLINE_SYMBOL_ERROR: " .. tostring(content), 0) end
    if changed then block.content = content; return block end
end

if not FORMAT:match("docx") then return {} end
return { { Para = process, Plain = process, Header = process } }
