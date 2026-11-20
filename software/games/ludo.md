# Ludo: A Board-Path Demonstration

This project is a compact WinForms Ludo-style board game. It models four coloured home paths, four coloured coins, a circular common route, two dice, rounds, and a small move-history panel.

The implementation is closer to a race-board prototype than a complete commercial Ludo engine. It gives each player one coin, advances the coins around colour-specific lists of board positions, and allows an index to become a “home” position.

---

## 1. Application Structure

The project starts `LudoScreen`, a `Windows.Forms.Form`, because the VB project declares it as the startup object:

```vb
<StartupObject>Cselian.Games.Ludo.LudoScreen
```

The form owns the runtime state:

```vb
Dim board As New Board
Dim coins As List(Of Coin)
Dim currentPlayer As Integer
Dim currentRound As Round
```

The related classes divide responsibilities:

| Class | Responsibility |
|---|---|
| `LudoScreen` | Application UI, dice, player turns, painting |
| `Board` | Board coordinates and colour-specific paths |
| `Block` | One grid block and its visual colour |
| `BlockType` | Red, Green, Blue, Yellow, Default, and Home |
| `Coin` | A player's coin type, index, block, and colour |
| `Round` | One row in the move-history `ListView` |

The form does not store a board as 15 by 15 cells. It stores a list of `Block` coordinates and asks `Coin.Block` for the current block position.

---

## 2. Blocks and Block Types

`BlockType` describes every square category:

```vb
Public Enum BlockType
    [Default]
    Red
    Blue
    Green
    Yellow
    Home
End Enum
```

`Default` is the ordinary outer route. Red, Yellow, Green, and Blue identify coloured final approach blocks. `Home` represents the central destination.

`Block` has two grid coordinates and a block type:

```vb
Public Structure Block
    Property X As Integer
    Property Y As Integer
    Property Type As BlockType
End Structure
```

It also maps the type to a drawing colour:

```vb
Select Case _blockType
    Case ludo.BlockType.Blue
        Return Drawing.Color.Blue
    Case ludo.BlockType.Default
        Return SystemColors.ControlDark
    Case ludo.BlockType.Green
        Return Drawing.Color.Green
    Case ludo.BlockType.Red
        Return Drawing.Color.Red
    Case ludo.BlockType.Yellow
        Return Drawing.Color.Yellow
    Case ludo.BlockType.Home
        Return Drawing.Color.White
End Select
```

Coordinates are deliberately 1-based and correspond to a 25-sized grid. The home and start areas use coordinates around columns and rows 10 through 14.

---

## 3. Coins and Movement State

`Coin` contains only the information needed for this board:

```vb
Public ReadOnly Property Type As BlockType
Public Index As Integer
Public Block As Block
```

`Index` is the coin's position in a colour-specific path list. `Block` is the corresponding coordinate on the board.

A new coin starts outside the path:

```vb
Dim c As New Coin(type)
c.Index = -1
AdvanceCoin(c, 1)
```

With index `-1`, advancing one pace produces index `0`. The board then obtains block index 0 from the selected coloured path.

The coin's visual colour is intentionally slightly lighter than the board block's colour:

```vb
Select Case _type
    Case BlockType.Blue
        Return Drawing.Color.LightBlue
    Case BlockType.Green
        Return Drawing.Color.LightGreen
    Case BlockType.Red
        Return Drawing.Color.Magenta
    Case BlockType.Yellow
        Return Drawing.Color.LightGoldenrodYellow
End Select
```

Using Magenta for Red and LightBlue for Blue makes the coin distinct from the square behind it.

---

## 4. Board Construction

The `Board` constructor creates ordinary outer blocks with `BlockBuilder`.

`BlockBuilder.GetBlocks` starts at an X/Y coordinate and moves in the requested direction:

```vb
While count > 0
    _x += dX
    _y += dY

    Dim b As New Block
    b.Type = type
    b.X = _x
    b.Y = _y
    list.Add(b)
    count -= 1
End While
```

The first half of `Board.New` strings together 12 groups of ordinary blocks. The groups move left, down, right, or up and create the outer board route.

Then the constructor creates four 10-block coloured approaches:

```vb
Dim red As Block() =
    New BlockBuilder(12, 1).GetBlocks(BlockType.Red, 0, 1, 10)

Dim yellow As Block() =
    New BlockBuilder(1, 12).GetBlocks(BlockType.Yellow, 1, 0, 10)

Dim green As Block() =
    New BlockBuilder(12, 23).GetBlocks(BlockType.Green, 0, -1, 10)

Dim blue As Block() =
    New BlockBuilder(23, 12).GetBlocks(BlockType.Blue, -1, 0, 10)
```

The final home block is also created explicitly:

```vb
Dim home As Block() =
    New BlockBuilder(12, 12).GetBlocks(BlockType.Home, 0, 0, 1)
```

Every coloured approach block is later appended to `board.Blocks` so it is painted.

---

## 5. Colour-Specific Path Lists

The key idea is that each coin does not share a single physical route list. `Board` builds four circular path lists:

```vb
reds
yellows
greens
blues
```

Each list begins with the outer-route segment for that coin's start, rotates to the correct entry position, and eventually appends that colour's approach blocks and home block.

For example, Red starts from the outer route and then appends Red:

```vb
reds = _blocks.GetRange(0, 88)
reds.AddRange(reds.GetRange(0, 1).ToArray())
reds.AddRange(red)
reds.AddRange(home)
```

Yellow, Green, and Blue perform the equivalent operation with different outer-route slices. This creates four logical starting offsets of 22 blocks:

- Yellow: block 22
- Green: block 44
- Blue: block 66

Red's starting point is index 0.

Finally, each list inserts a separate start block as index 0:

```vb
start = New Block
start.X = 14
start.Y = 1
start.Type = BlockType.Red

reds.Insert(0, start)
_blocks.Add(start)
```

The other three start blocks are placed beside the appropriate board edge:

| Coin | X | Y | Type |
|---|---|---|---|
| Red | 14 | 1 | Red |
| Green | 10 | 23 | Green |
| Yellow | 1 | 10 | Yellow |
| Blue | 23 | 14 | Blue |

`HomeIndex` is set to the Red path count:

```vb
_homeIndex = reds.Count
```

All four path lists are expected to have matching lengths, so this value acts as the shared race limit.

---

## 6. Advancing a Coin

`AdvanceCoin` validates and updates one coin:

```vb
If coin.Index + paces >= HomeIndex Then
    Return False
Else
    coin.Index += paces

    Select Case coin.Type
        Case BlockType.Blue
            l = blues
        Case BlockType.Green
            l = greens
        Case BlockType.Red
            l = reds
        Case Else
            l = yellows
    End Select

    coin.Block = l.ToArray()(coin.Index)
    Return True
End If
```

The coin is advanced only if the destination index is less than `HomeIndex`. It is not allowed to land exactly at or beyond the home limit.

Because `InsertCoin` calls advance by one from index `-1`, a newly inserted coin starts at path index 0.

The current final block and the exact HomeIndex boundary are therefore:

```text
Valid indices: 0 through HomeIndex - 1
Rejected destination: HomeIndex or greater
```

This means the game can detect overshooting the final position but does not distinguish exact completion from all indices below the final block.

---

## 7. Form Initialisation and Board Reset

The `LudoScreen` constructor creates the board, resets the game, and builds UI columns.

First it resets:

```vb
Reset_Click(Nothing, EventArgs.Empty)
```

Then it adds BlockTypes to the Path `ListBox`:

```vb
Dim items As New List(Of Object)
For Each o As Object In [Enum].GetValues(BlockType.Blue.GetType())
    items.Add(o)
Next

items.RemoveAt(items.Count - 1)
Path.Items.AddRange(items.ToArray())
```

It removes `Home`, leaving ordinary and coloured types. It also removes Default before creating round columns.

Each player receives a one-letter column:

```vb
For Each b As BlockType In items
    Dim col As New ColumnHeader
    col.Text = b.ToString().Substring(0, 1)
    col.Tag = b
    col.Width = 46
    Rounds.Columns.Add(col)
Next
```

The Reset handler creates one coin per player:

```vb
coins = New List(Of Coin)
coins.Add(board.InsertCoin(BlockType.Red))
coins.Add(board.InsertCoin(BlockType.Blue))
coins.Add(board.InsertCoin(BlockType.Green))
coins.Add(board.InsertCoin(BlockType.Yellow))
```

It creates the first round and enables the Play button again.

---

## 8. The Play Button and Turn Loop

The Play handler advances `currentPlayer` cyclically.

At player 4 it resets to player 1 and starts a new round:

```vb
If currentPlayer = 4 Then
    currentPlayer = 1
    currentRound = New Round(currentRound.RoundIndex + 1)
    Rounds.Items.Add(currentRound)
Else
    currentPlayer += 1
End If
```

The coin is found by list position:

```vb
Dim c As Coin = coins(currentPlayer - 1)
```

The code rolls two dice, though its random-number calls are independent:

```vb
Dim die1Value As Integer =
    New Random(DateTime.Now.Millisecond).Next(1, 6)

Dim die2Value As Integer =
    New Random(die1Value).Next(1, 6)

Dim dieTotal = die1Value + die2Value
```

In .NET, `Next(1, 6)` includes 1 through 5, not 1 through 6. It therefore produces dice values only from 1 to 5. Each `Random` is seeded from the current millisecond or from the previous die value, rather than using one persistent random generator.

When the coin is at index above 90, the second die is hidden and set to zero:

```vb
If c.Index > 90 Then
    Die2.Visible = False
    die2Value = 0
Else
    Die2.Visible = True
End If
```

This is a late-race presentation rule, not an engine rule controlling exact home entry.

If a coin has reached `HomeIndex - 1`, the `pass_play` label repeats turn selection until the next player is found:

```vb
If board.HomeIndex.Equals(c.Index + 1) Then
    GoTo pass_play
End If
```

The current coin may therefore be skipped after it reaches its final index.

---

## 9. Painting the Board and Move History

The `Paint` handler calculates the grid size from the smaller form dimension:

```vb
Dim size As Integer =
    Math.Min(ClientSize.Height, ClientSize.Width) / 25
```

It then paints all board blocks:

```vb
For Each el As Block In board.Blocks
    Dim b As New SolidBrush(el.Color)
    e.Graphics.FillRectangle(
        b,
        el.X * size,
        el.Y * size,
        size - 3,
        size - 3)
Next
```

It paints every coin inside its current block:

```vb
For Each c As Coin In coins
    Dim b As New SolidBrush(c.Color)
    e.Graphics.FillRectangle(
        b,
        c.Block.X * size + 3,
        c.Block.Y * size + 3,
        size - 9,
        size - 9)
Next
```

The 3-pixel and 9-pixel adjustments leave a border around blocks and coins.

The form also can display numbered positions for the selected path. For every valid path index, it advances a temporary coin and draws `i`:

```vb
Dim c As New Coin(t)
For i As Integer = 1 To board.HomeIndex - 1
    board.AdvanceCoin(c, 1)
    e.Graphics.DrawString(
        i,
        Me.Font,
        Brushes.Black,
        c.Block.X * size,
        c.Block.Y * size + 2)
Next
```

This visual debug aid identifies the route currently chosen in the Path `ListBox`.

The `Round` class records a move using the coin type to find the matching column:

```vb
For Each col As ColumnHeader In Me.ListView.Columns
    If coin.Type.Equals(col.Tag) Then
        column = col
        Exit For
    End If
Next

SubItems(column.Index).Text =
    String.Format("{0} [{1}]", coin.Index, moves)
```

Each row contains the coin's destination index and dice total.

---

## 10. Win Condition and Implementation Limits

The end condition checks whether all four coins share both the same index and the final position:

```vb
If coins(0).Index.Equals(coins(1).Index) AndAlso
   coins(2).Index.Equals(coins(3).Index) AndAlso
   coins(1).Index.Equals(coins(2).Index) AndAlso
   coins(0).Index.Equals(board.HomeIndex - 1) Then
    Play.Enabled = False
End If
```

This is an unusual multiplayer completion rule: all four coins must converge at the same final index. In a normal Ludo board, independent players each complete their own final race.

Other limitations are significant:

- There is only one coin per player.
- Dice roll 1 through 5 because the upper bound is exclusive.
- Dice are rolled with separate `Random` instances.
- Capturing and safe blocks are not implemented.
- There is no six-roll bonus or extra turn.
- Exact standard Ludo home entry is not enforced.
- Completed coins are skipped with a `GoTo`.
- The game has no individual player win state.
- The board is painted as a grid of coloured blocks, not with star, wall, or home-area artwork.

A more complete engine could add multiple coins per player, random dice in 1 through 6, capture rules, extra turns for 6, exact-home validation, and an individual-winner state. The current code remains a useful compact example of WinForms painting, board coordinates, rotation of path lists, and round recording.