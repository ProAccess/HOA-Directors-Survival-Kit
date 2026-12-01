-- Shared Pandoc parser for inline ballot-symbol options in HTML, Word, and PDF output.
-- Reads the default size from inline-symbol-default.json and leaves code and images alone.
local M = {}

local symbols = { "☐", "☑", "☒", "▢" }

function M.load_default_size(path)
    local file, err = io.open(path, "r")
    if not file then error("HOA_INLINE_SYMBOL_CONFIG_ERROR: cannot read symbol default: " .. tostring(err), 0) end
    local text, read_err = file:read("*a")
    local closed, close_err = file:close()
    if not text or not closed then
        error("HOA_INLINE_SYMBOL_CONFIG_ERROR: cannot read symbol default: " .. tostring(read_err or close_err), 0)
    end
    text = text:match("^%s*(.-)%s*$")
    if (not text:match("^%d+$") and not text:match("^%d+%.%d+$"))
        or text:match("^0%d") then
        error("HOA_INLINE_SYMBOL_CONFIG_ERROR: symbol default must be a decimal number greater than 0 and at most 100", 0)
    end
    local value = tonumber(text)
    if not value or value <= 0 or value > 100 or value ~= value then
        error("HOA_INLINE_SYMBOL_CONFIG_ERROR: symbol default must be a decimal number greater than 0 and at most 100", 0)
    end
    return value
end

local source = debug.getinfo(1, "S").source
if source:sub(1, 1) ~= "@" then
    error("HOA_INLINE_SYMBOL_CONFIG_ERROR: cannot locate symbol configuration", 0)
end
local script_dir = source:sub(2):match("^(.*[/\\])") or ""
local default_size = M.load_default_size(script_dir .. "../inline-symbol-default.json")

local function number(text)
    if not text:match("^%d+%.?%d*$") and not text:match("^%.%d+$") then
        return nil
    end
    local value = tonumber(text)
    if not value or value ~= value or value == math.huge then
        return nil
    end
    return value
end

local function apparent_options(text)
    return text:match("^%s*[%d%.]") or text:match("^%s*[sS][%d%.%+%-]")
        or text:match("^%s*[cC]#") or text:match("^%s*[yY][%d%.%+%-]")
end

local function parse_options(text)
    local result = { size = default_size, relative = true }
    local seen = {}
    for rawToken in (text .. ","):gmatch("(.-),") do
        local token = rawToken:match("^%s*(.-)%s*$")
        local kind, value
        if token:match("^[cC]") then
            kind = "color"
            value = token:match("^[cC](#[%da-fA-F]+)$")
            if not value or #value ~= 7 then
                return nil, "color must be a six-digit hexadecimal value, such as c#336699"
            end
            result.color = value:upper()
        elseif token:match("^[yY]") then
            kind = "offset"
            local raw = token:match("^[yY]([%+%-]?[%d%.]+)px$")
            local sign = raw and raw:match("^%-") and -1 or 1
            value = raw and number(raw:gsub("^[%+%-]", ""))
            if not value or value > 1000 then
                return nil, "vertical offset must be in pixels from -1000px to 1000px, such as y-2px"
            end
            result.offset = sign * value
        else
            kind = "size"
            local sized = token:match("^[sS](.*)$")
            local raw = sized or token
            local unit = raw:match("(em)$") or raw:match("(pt)$") or raw:match("(x)$") or ""
            if unit ~= "" then raw = raw:sub(1, -#unit - 1) end
            value = number(raw)
            if not value or value <= 0 or (unit == "pt" and not sized)
                or (unit == "pt" and value > 1638) or (unit ~= "pt" and value > 100) then
                return nil, "size must be a positive multiplier up to 100 or an s-prefixed point size up to 1638pt"
            end
            result.size = value
            result.relative = unit ~= "pt"
        end
        if seen[kind] then return nil, "duplicate " .. kind .. " option" end
        seen[kind] = true
    end
    return result
end

-- Returns alternating plain-text and symbol records for contiguous inline text.
function M.parse(text)
    local parts, cursor = {}, 1
    while cursor <= #text do
        local start, glyph
        for _, candidate in ipairs(symbols) do
            local at = text:find(candidate, cursor, true)
            if at and (not start or at < start) then start, glyph = at, candidate end
        end
        if not start then break end
        if start > cursor then
            parts[#parts + 1] = { text = text:sub(cursor, start - 1) }
        end
        cursor = start + #glyph
        local options = { size = default_size, relative = true }
        if text:sub(cursor, cursor) == "(" then
            local finish = text:find(")", cursor + 1, true)
            local contents = text:sub(cursor + 1, finish and finish - 1 or #text)
            if apparent_options(contents) then
                if not finish then
                    return nil, "missing closing parenthesis after " .. glyph
                end
                local err
                options, err = parse_options(contents)
                if not options then return nil, "invalid options for " .. glyph .. ": " .. err end
                cursor = finish + 1
            end
        end
        options.symbol = glyph
        parts[#parts + 1] = options
    end
    if cursor <= #text then parts[#parts + 1] = { text = text:sub(cursor) } end
    return parts
end

-- Process each contiguous sequence of Str and Space nodes together, so options
-- may cross Pandoc node boundaries. Images and code remain literal.
function M.transform_inlines(inlines, render)
    local output = pandoc.List()
    local changed = false
    local index = 1
    local function append_text(text)
        local pos = 1
        while pos <= #text do
            if text:sub(pos, pos) == " " then
                output:insert(pandoc.Space())
                pos = pos + 1
            else
                local nextSpace = text:find(" ", pos, true) or (#text + 1)
                output:insert(pandoc.Str(text:sub(pos, nextSpace - 1)))
                pos = nextSpace
            end
        end
    end
    while index <= #inlines do
        local inline = inlines[index]
        if inline.t == "Str" or inline.t == "Space" then
            local original, chunks = {}, {}
            while index <= #inlines and (inlines[index].t == "Str" or inlines[index].t == "Space") do
                local node = inlines[index]
                original[#original + 1] = node
                chunks[#chunks + 1] = node.t == "Space" and " " or node.text
                index = index + 1
            end
            local parts, err = M.parse(table.concat(chunks))
            if not parts then error(err, 0) end
            local found = false
            for _, part in ipairs(parts) do
                if part.symbol then found = true; break end
            end
            if found then
                changed = true
                for _, part in ipairs(parts) do
                    if part.text then append_text(part.text)
                    else
                        for _, node in ipairs(render(part)) do output:insert(node) end
                    end
                end
            else
                for _, node in ipairs(original) do output:insert(node) end
            end
        else
            if inline.t ~= "Image" and inline.t ~= "Code" and inline.content
                and inline.t ~= "Note" then
                local content, nestedChanged = M.transform_inlines(inline.content, render)
                if nestedChanged then
                    inline.content = content
                    changed = true
                end
            end
            output:insert(inline)
            index = index + 1
        end
    end
    return output, changed
end

return M
