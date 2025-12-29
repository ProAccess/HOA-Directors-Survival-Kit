
{let("logo_file", ifThen(valueExists(edu_org_abbrev), "images-md/logo-" + edu_org_abbrev + ".png"))}

![This is important.]({logo_file})