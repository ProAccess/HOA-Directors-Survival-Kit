-- Include boundaries retain source-relative link context after chapters are merged.
local function decode(value)
    return (value:gsub("%%(%x%x)", function(hex)
        return string.char(tonumber(hex, 16))
    end))
end

local function normalize(path)
    local parts = {}
    for part in path:gmatch("[^/]+") do
        if part == ".." then
            if #parts > 0 and parts[#parts] ~= ".." then
                table.remove(parts)
            else
                parts[#parts + 1] = part
            end
        elseif part ~= "." then
            parts[#parts + 1] = part
        end
    end
    return table.concat(parts, "/")
end

-- Older supported Pandoc versions visit all inlines before block callbacks.
-- Visit source boundaries in document order instead.
local function walkBlocks(blocks, filter)
    local result = {}
    for _, block in ipairs(blocks) do
        if block.t == "RawBlock" then
            local replacement = filter.RawBlock(block)
            if replacement == nil then result[#result + 1] = block end
        else
            if block.t == "Div" or block.t == "BlockQuote" then
                block.content = walkBlocks(block.content, filter)
            elseif block.t == "BulletList" or block.t == "OrderedList" then
                for index, item in ipairs(block.content) do
                    block.content[index] = walkBlocks(item, filter)
                end
            elseif block.t == "DefinitionList" then
                for _, item in ipairs(block.content) do
                    for index, definition in ipairs(item[2]) do
                        item[2][index] = walkBlocks(definition, filter)
                    end
                end
            else
                block = pandoc.walk_block(block, filter)
                if block.t == "Header" and filter.Header then filter.Header(block) end
            end
            result[#result + 1] = block
        end
    end
    return result
end

local function sourceHeadings()
    local contents, active = {}, {}
    for _, filename in ipairs(PANDOC_STATE.input_files) do
        if filename ~= "-" then
            local file, message = io.open(filename, "r")
            if not file then error(message) end
            local text = file:read("*a")
            file:close()
            local cursor = 1
            while true do
                local first, last, marker = text:find("<!%-%-hoa%-source:(.-)%-%->", cursor)
                if not first then break end
                for _, path in ipairs(active) do
                    contents[path][#contents[path] + 1] = text:sub(cursor, first - 1)
                end
                local path = marker:match("^start:(.*)$")
                if path then
                    path = normalize(decode(path))
                    contents[path] = contents[path] or {}
                    active[#active + 1] = path
                elseif marker == "end" then
                    if #active == 0 then error("Unmatched publication source boundary") end
                    table.remove(active)
                end
                cursor = last + 1
            end
            for _, path in ipairs(active) do
                contents[path][#contents[path] + 1] = text:sub(cursor)
            end
        end
    end
    if #active ~= 0 then error("Unclosed publication source boundary") end
    local headings = {}
    for path, parts in pairs(contents) do
        headings[path] = {}
        -- Reparse each chapter independently so explicit IDs and local duplicate
        -- suffixes come from Pandoc itself, not a second slugging implementation.
        local chapter = pandoc.read(table.concat(parts), "markdown")
        walkBlocks(chapter.blocks, {
            RawBlock = function() end,
            Header = function(header)
                headings[path][#headings[path] + 1] = header.identifier
            end
        })
    end
    return headings
end

function Pandoc(doc)
    local analyze = os.getenv("HOAKIT_ANALYZE_PUBLICATION_SOURCES") == "1"
    local localHeadings = not analyze and sourceHeadings() or nil
    local sources, stack = {}, {}
    local boundaryCount, needed, counting = 0, {}, true
    local function boundary(block)
        if block.format ~= "html" then return end
        local path = block.text:match("^<!%-%-hoa%-source:start:(.-)%-%->$")
        if path then
            if counting then boundaryCount = boundaryCount + 1 end
            path = normalize(decode(path))
            if path == "" then error("Invalid publication source path") end
            stack[#stack + 1] = path
            sources[path] = sources[path] or {anchors = {}, position = 0}
            return true
        elseif block.text == "<!--hoa-source:end-->" then
            if counting then boundaryCount = boundaryCount + 1 end
            if #stack == 0 then error("Unmatched publication source boundary") end
            table.remove(stack)
            return true
        end
    end

    walkBlocks(doc.blocks, {
        RawBlock = function(block) boundary(block) end,
        Header = function(header)
            if analyze then return end
            for _, path in ipairs(stack) do
                local source = sources[path]
                source.first = source.first or header.identifier
                source.position = source.position + 1
                local ids = localHeadings[path]
                local id = ids and ids[source.position]
                if not id then
                    error("Cannot determine local heading ID for publication source: " .. path)
                end
                source.anchors[id] = header.identifier
            end
        end
    })
    if #stack ~= 0 then error("Unclosed publication source boundary") end
    counting = false
    if not analyze then
        for path, source in pairs(sources) do
            if not localHeadings[path] or #localHeadings[path] ~= source.position then
                error("Publication heading context does not match source: " .. path)
            end
        end
    end

    doc.blocks = walkBlocks(doc.blocks, {
        RawBlock = function(block)
            if boundary(block) then return {} end
        end,
        Link = function(link)
            local target = link.target
            if target:match("^[%a][%w+.-]*:") or target:match("^[/#?]") then return end
            local path, fragment = target:match("^([^#]+)#(.*)$")
            path = path or target
            if not path:lower():match("%.md$") then return end
            local current = stack[#stack]
            local directory = current and current:match("^(.*)/") or ""
            local resolved = normalize((directory ~= "" and directory .. "/" or "") .. decode(path))
            -- Some existing chapters use template-root paths, as include calls do.
            -- Prefer the source-relative destination; never match by basename.
            local source = sources[resolved] or sources[normalize(decode(path))]
            if analyze then
                -- Keep both potential destinations, so removing one cannot change
                -- the source-relative versus template-root resolution preference.
                if current then needed[current] = true end
                if sources[resolved] then needed[resolved] = true end
                local rootPath = normalize(decode(path))
                if sources[rootPath] then needed[rootPath] = true end
                return
            end
            if not source then return end
            local id
            if fragment and fragment ~= "" then
                id = source.anchors[decode(fragment)]
            else
                id = source.first
            end
            if not id then
                io.stderr:write("WARNING: Unresolved included-chapter link: " .. target .. "\n")
                return
            end
            link.target = "#" .. id
            return link
        end
    })
    if analyze then
        local paths = {}
        for path in pairs(needed) do paths[#paths + 1] = path end
        table.sort(paths)
        local blocks = {pandoc.Plain({pandoc.Str("HOAKIT-SOURCES-1:" .. boundaryCount)})}
        for _, path in ipairs(paths) do
            local encoded = path:gsub("[^A-Za-z0-9._/-]", function(c)
                return string.format("%%%02X", string.byte(c))
            end)
            blocks[#blocks + 1] = pandoc.Plain({pandoc.Str(encoded)})
        end
        return pandoc.Pandoc(blocks)
    end
    return doc
end
