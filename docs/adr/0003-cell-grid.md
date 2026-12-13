# Cells are one Web Mercator grid, sized true at 45° latitude

An Approximate catch is shown as the **cell** its position falls in, and the overview maps shade cells. The spec asks for cells that are a fixed grid, the same for every site, about 250 m, 1 km or 5 km across, and that nest, so the squares a map merges as it zooms out are made of whole cells. creel's cells are squares of Web Mercator, the projection every creel map is drawn in. The world is cut into 113,360 × 113,360 cells of about 250 m. A 1 km cell is 4 × 4 of those, and a 5 km cell is 5 × 5 of the 1 km ones. 113,360 is a multiple of 20, so every size fits across the world a whole number of times. Sizes are true at 45° latitude. A cell's ground size follows the cosine of its latitude: about 1.4 times the named size at the equator, 1.2 times at 30°, 0.7 times at 60°. Each cell looks square on every creel map, and neighbouring cells share their edges exactly. A cell is saved with its catch as its ID, such as `1km-8321-11873` (size, column from 180° west, row from the projection's northern edge). The code is in `includes/class-cell.php`.

Decided while building [Privacy levels and the catch page map](https://github.com/bennyp3333/creel/issues/41).

## Considered options

- **A grid of whole degrees of latitude and longitude, with each row's width set by its own latitude**, so every cell is the same size on the ground. It was rejected because rows of different widths don't line up, so merged squares can't be made of whole cells.
- **Degree cells with one width, set for the site's own latitude**, as the map prototype did. It was rejected because the grid would then differ from site to site, which the spec rules out, and it still distorts away from that latitude.
- **Web Mercator map tiles (zoom 15 for about 1 km).** They're the same idea, but sizes can only double, so there's no 5 km size (zoom 12 is about 7 km at 45° and zoom 13 about 3.5 km). They're also true at about 35°, which makes cells smaller for most of the world's anglers.

## Consequences

- At high latitudes cells are smaller on the ground than their name says (about 700 m for "about 1 km" at 60° north), so they show a little more there. Near the equator they're bigger, which only shows less.
- Smaller cells nest whole inside bigger ones. When the cell size changes, the public view shows a cell saved at a smaller size as the bigger cell that holds it, so the new size applies at once, before every catch's cell has been made again.
- A merged square on the map is a block of 2 × 2, 4 × 4… cells counted from the grid's corner, worked out from the cells' column and row numbers alone.
- Changing the grid later would change every saved cell and every cell in an address, so it would need a data upgrade.
