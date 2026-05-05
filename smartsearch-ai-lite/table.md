| Component | How It Works |
| --- | --- |
| Intent Parser | Rule-based regex patterns extract price, color, occasion, gender from natural language queries |
| Search Index | Custom MySQL table stores tokenized product terms with weights (name = 3.0, category = 2.0, description = 0.5) |
| Synonyms | Expandable synonym dictionary maps "lal" → "red", "shaadi" → "wedding", etc. |
| Scoring | SQL query calculates weighted match scores; PHP applies boosts for color/category matches |
| Ranking | Products sorted by final score; filters applied for price, stock status |